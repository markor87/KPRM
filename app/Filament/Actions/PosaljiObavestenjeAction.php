<?php

namespace App\Filament\Actions;

use App\Filament\Resources\SablonObavestenjaResource;
use App\Models\PodaciORadnomMestu;
use App\Models\SablonObavestenja;
use App\Models\User;
use App\Services\ObavestenjeOIspravci;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\HtmlString;

/**
 * „Пошаљи обавештење" на радном месту. Лево колега бира шаблон и кориснике (сви који
 * виде радно место, унапред означени), десно види мејл онако како ће стићи. Текст се
 * дорађује само на захтев. Слање тражи потврду са бројем прималаца и иде одмах.
 * Користи се у табели радних места и на страници измене.
 */
class PosaljiObavestenjeAction
{
    public static function make(): Action
    {
        return Action::make('posaljiObavestenje')
            ->label('Пошаљи обавештење')
            ->icon('heroicon-o-envelope')
            ->color('warning')
            ->visible(fn (): bool => ObavestenjeOIspravci::smeKorisnik())
            ->modalHeading(fn (PodaciORadnomMestu $record): string => "Обавештење о исправци — радно место {$record->getKey()}")
            ->modalDescription(fn (PodaciORadnomMestu $record): string => trim($record->naziv_radnog_mesta . ' · ' . $record->organRelation?->organ, ' ·'))
            ->modalWidth('5xl')
            ->fillForm(function (PodaciORadnomMestu $record): array {
                $data = [
                    'primaoci' => app(ObavestenjeOIspravci::class)->primaoci($record)->pluck('id')->all(),
                    'izmena_teksta' => false,
                ];

                // Кад постоји само један шаблон уз радно место, нема шта да се бира.
                $sabloni = SablonObavestenja::query()->vrsta(SablonObavestenja::VRSTA_RADNO_MESTO)->get();

                if ($sabloni->count() === 1) {
                    $data = [...$data, 'sablon_id' => $sabloni->first()->id, ...static::izSablona($sabloni->first(), $record)];
                }

                return $data;
            })
            ->schema(fn (PodaciORadnomMestu $record): array => [
                Grid::make(2)->schema([
                    Section::make('Шаблон и примаоци')
                        ->schema([
                            Select::make('sablon_id')
                                ->label('Шаблон')
                                ->options(fn (): array => SablonObavestenja::query()
                                    ->vrsta(SablonObavestenja::VRSTA_RADNO_MESTO)
                                    ->orderBy('naziv')
                                    ->pluck('naziv', 'id')
                                    ->all())
                                ->helperText(fn (): ?string => SablonObavestenja::query()->vrsta(SablonObavestenja::VRSTA_RADNO_MESTO)->exists()
                                    ? null
                                    : 'Још нема шаблона „Уз радно место" — направите га у „' . SablonObavestenjaResource::getNavigationLabel() . '".')
                                ->native(false)
                                ->live()
                                ->afterStateUpdated(function ($state, Set $set) use ($record): void {
                                    $sablon = SablonObavestenja::query()->vrsta(SablonObavestenja::VRSTA_RADNO_MESTO)->find($state);

                                    foreach (static::izSablona($sablon, $record) as $polje => $vrednost) {
                                        $set($polje, $vrednost);
                                    }
                                }),
                            CheckboxList::make('primaoci')
                                ->label('Примаоци')
                                ->helperText('Корисници који виде ово радно место. Сваки добија засебан мејл.')
                                ->options(fn (): array => app(ObavestenjeOIspravci::class)
                                    ->primaoci($record)
                                    ->mapWithKeys(fn (User $u): array => [$u->id => new HtmlString(e($u->name) . ' <span style="opacity:.6;font-size:.85em;white-space:nowrap">' . e($u->email) . '</span>')])
                                    ->all())
                                ->bulkToggleable()
                                ->live(),
                            TextEntry::make('broj_primalaca')
                                ->hiddenLabel()
                                ->state(fn (Get $get): string => 'Изабрано: ' . count($get('primaoci') ?? [])
                                    . ' од ' . app(ObavestenjeOIspravci::class)->primaoci($record)->count())
                                ->weight('bold'),
                        ])
                        ->columnSpan(1),

                    Section::make('Преглед мејла')
                        ->schema([
                            TextEntry::make('pregled')
                                ->hiddenLabel()
                                ->state(fn (Get $get): HtmlString => static::pregledMejla(
                                    (string) $get('naslov'),
                                    (string) $get('tekst'),
                                    $get('odgovor_na'),
                                )),
                            Toggle::make('izmena_teksta')
                                ->label('Измени текст за овај случај')
                                ->helperText('Шаблон остаје непромењен.')
                                ->visible(fn (Get $get): bool => filled($get('sablon_id')))
                                ->live(),
                            TextInput::make('naslov')
                                ->label('Наслов')
                                ->maxLength(255)
                                ->visible(fn (Get $get): bool => (bool) $get('izmena_teksta'))
                                ->live(onBlur: true),
                            Textarea::make('tekst')
                                ->label('Текст')
                                ->rows(8)
                                ->visible(fn (Get $get): bool => (bool) $get('izmena_teksta'))
                                ->live(onBlur: true),
                            TextInput::make('odgovor_na')
                                ->label('Одговор стиже на')
                                ->email()
                                ->maxLength(255)
                                ->visible(fn (Get $get): bool => (bool) $get('izmena_teksta'))
                                ->live(onBlur: true),
                        ])
                        ->columnSpan(1),
                ]),
            ])
            // Подразумевано „Пошаљи" се замењује дугметом које прво тражи потврду са бројем
            // прималаца.
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Откажи')
            ->extraModalFooterActions([
                Action::make('potvrdiObavestenje')
                    ->label(fn (array $mountedActions): string => 'Пошаљи (' . count($mountedActions[0]->getRawData()['primaoci'] ?? []) . ')')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalIcon('heroicon-o-paper-airplane')
                    ->modalHeading(fn (array $mountedActions): string => 'Послати мејл на ' . count($mountedActions[0]->getRawData()['primaoci'] ?? []) . ' адреса?')
                    ->modalDescription('Мејл одлази одмах и слање се не може опозвати.')
                    ->modalSubmitActionLabel('Да, пошаљи')
                    ->modalCancelActionLabel('Не')
                    ->action(function (array $mountedActions, Action $action): void {
                        $roditelj = $mountedActions[0];
                        $data = $roditelj->getRawData();
                        $record = $roditelj->getRecord();
                        $greska = static::proveri($data);

                        if (! $record instanceof PodaciORadnomMestu || $greska !== null) {
                            Notification::make()
                                ->title('Слање није покренуто')
                                ->body($greska ?? 'Радно место није пронађено.')
                                ->danger()
                                ->send();

                            $action->halt();
                        }

                        $rezultat = app(ObavestenjeOIspravci::class)->posalji(
                            $record,
                            $data['primaoci'] ?? [],
                            trim($data['naslov']),
                            trim($data['tekst']),
                            trim($data['odgovor_na']),
                        );

                        if ($rezultat['poslato'] !== []) {
                            Notification::make()
                                ->title('Обавештење послато')
                                ->body('Послато: ' . implode(', ', $rezultat['poslato']))
                                ->success()
                                ->send();
                        }

                        if ($rezultat['neuspelo'] !== []) {
                            Notification::make()
                                ->title('Слање није успело')
                                ->body('Није послато: ' . implode(', ', $rezultat['neuspelo']))
                                ->danger()
                                ->persistent()
                                ->send();
                        }
                    })
                    ->cancelParentActions(),
            ]);
    }

    /**
     * Наслов, текст и адреса из шаблона, са пољима радног места већ попуњеним.
     *
     * @return array{naslov: ?string, tekst: ?string, odgovor_na: ?string}
     */
    protected static function izSablona(?SablonObavestenja $sablon, PodaciORadnomMestu $record): array
    {
        if (! $sablon) {
            return ['naslov' => null, 'tekst' => null, 'odgovor_na' => null];
        }

        $servis = app(ObavestenjeOIspravci::class);

        return [
            'naslov' => $servis->popuni($sablon->naslov, $record),
            'tekst' => $servis->popuni($sablon->tekst, $record),
            'odgovor_na' => $sablon->odgovor_na,
        ];
    }

    /**
     * Дугме за потврду је угнежђена акција и добија необрађене податке форме, па се
     * провера ради овде.
     */
    protected static function proveri(array $data): ?string
    {
        if (blank($data['sablon_id'] ?? null)) {
            return 'Изаберите шаблон.';
        }

        if (empty($data['primaoci'])) {
            return 'Изаберите бар једног примаоца.';
        }

        if (blank($data['naslov'] ?? null) || blank($data['tekst'] ?? null)) {
            return 'Наслов и текст мејла не смеју бити празни.';
        }

        if (! filter_var(trim((string) ($data['odgovor_na'] ?? '')), FILTER_VALIDATE_EMAIL)) {
            return 'Адреса за одговор није исправна.';
        }

        return null;
    }

    protected static function pregledMejla(string $naslov, string $tekst, ?string $odgovorNa): HtmlString
    {
        if ($naslov === '' && $tekst === '') {
            return new HtmlString('<span style="opacity:.6">Изаберите шаблон да видите мејл.</span>');
        }

        return new HtmlString(
            '<div style="font-weight:600;margin-bottom:.5rem">' . e($naslov) . '</div>'
            . '<div style="border-top:1px solid rgba(127,127,127,.3);padding-top:.5rem;line-height:1.5">' . nl2br(e($tekst)) . '</div>'
            . ($odgovorNa ? '<div style="margin-top:.75rem;opacity:.6;font-size:.85em">Одговор стиже на: ' . e($odgovorNa) . '</div>' : '')
        );
    }
}
