<?php

namespace App\Filament\Actions;

use App\Models\SablonObavestenja;
use App\Models\SifarnikOrgani;
use App\Models\User;
use App\Services\ObavestenjeOIspravci;
use App\Services\OpsteObavestenje;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Spatie\Permission\Models\Role;

/**
 * „Пошаљи" уз опште шаблон. Лево колега бира коме се шаље (свима са улогом, корисницима
 * изабраних органа или изабраним корисницима), десно види мејл онако како ће стићи
 * првом примаоцу. Текст се дорађује само на захтев. Слање тражи потврду са бројем
 * прималаца, а мејлови иду у ред чекања.
 */
class PosaljiOpsteObavestenjeAction
{
    public const NACIN_ULOGA = 'uloga';

    public const NACIN_ORGANI = 'organi';

    public const NACIN_KORISNICI = 'korisnici';

    /** Колико имена прималаца се исписује пре „и још N". */
    private const IMENA_U_PREGLEDU = 6;

    public static function make(): Action
    {
        return Action::make('posaljiOpste')
            ->label('Пошаљи')
            ->icon('heroicon-o-paper-airplane')
            ->color('success')
            ->visible(fn (SablonObavestenja $record): bool => $record->jeOpste() && ObavestenjeOIspravci::smeKorisnik())
            ->modalHeading(fn (SablonObavestenja $record): string => "Слање обавештења — {$record->naziv}")
            ->modalWidth('5xl')
            ->fillForm(fn (SablonObavestenja $record): array => [
                'nacin' => self::NACIN_ULOGA,
                'uloge' => Role::query()->where('name', 'User')->exists() ? ['User'] : [],
                'organi' => [],
                'korisnici' => [],
                'izmena_teksta' => false,
                'naslov' => $record->naslov,
                'tekst' => $record->tekst,
            ])
            ->schema([
                Grid::make(2)->schema([
                    Section::make('Примаоци')
                        ->schema([
                            Radio::make('nacin')
                                ->label('Коме се шаље')
                                ->options([
                                    self::NACIN_ULOGA => 'Свим корисницима са улогом',
                                    self::NACIN_ORGANI => 'Корисницима изабраних органа',
                                    self::NACIN_KORISNICI => 'Изабраним корисницима',
                                ])
                                ->required()
                                ->live(),
                            CheckboxList::make('uloge')
                                ->label('Улоге')
                                ->options(fn (): array => Role::query()
                                    ->withCount('users')
                                    ->orderBy('name')
                                    ->get()
                                    ->mapWithKeys(fn (Role $r): array => [$r->name => "{$r->name} ({$r->users_count})"])
                                    ->all())
                                ->columns(2)
                                ->visible(fn (Get $get): bool => $get('nacin') === self::NACIN_ULOGA)
                                ->live(),
                            Select::make('organi')
                                ->label('Органи')
                                ->options(fn (): array => SifarnikOrgani::query()->orderBy('organ')->pluck('organ', 'id')->all())
                                ->multiple()
                                ->searchable()
                                ->visible(fn (Get $get): bool => $get('nacin') === self::NACIN_ORGANI)
                                ->live(),
                            Select::make('korisnici')
                                ->label('Корисници')
                                ->helperText('Претрага по имену или мејлу.')
                                ->options(fn (): array => User::query()
                                    ->whereNotNull('email')
                                    ->orderBy('name')
                                    ->get(['id', 'name', 'email'])
                                    ->mapWithKeys(fn (User $u): array => [$u->id => "{$u->name} ({$u->email})"])
                                    ->all())
                                ->multiple()
                                ->searchable()
                                ->visible(fn (Get $get): bool => $get('nacin') === self::NACIN_KORISNICI)
                                ->live(),
                            TextEntry::make('spisak_primalaca')
                                ->hiddenLabel()
                                ->state(fn (Get $get): HtmlString => static::opisPrimalaca(static::primaociIzForme($get))),
                        ])
                        ->columnSpan(1),

                    Section::make('Преглед мејла')
                        ->description(fn (Get $get): string => ($prvi = static::primaociIzForme($get)->first())
                            ? "Овако ће стићи кориснику {$prvi->name}."
                            : 'Изаберите примаоце да видите попуњен мејл.')
                        ->schema([
                            TextEntry::make('pregled')
                                ->hiddenLabel()
                                ->state(fn (Get $get): HtmlString => static::pregledMejla(
                                    (string) $get('naslov'),
                                    (string) $get('tekst'),
                                    static::primaociIzForme($get)->first(),
                                )),
                            Toggle::make('izmena_teksta')
                                ->label('Измени текст за ово слање')
                                ->helperText('Шаблон остаје непромењен.')
                                ->live(),
                            TextInput::make('naslov')
                                ->label('Наслов')
                                ->maxLength(255)
                                ->visible(fn (Get $get): bool => (bool) $get('izmena_teksta'))
                                ->live(onBlur: true),
                            Textarea::make('tekst')
                                ->label('Текст')
                                ->helperText(collect(OpsteObavestenje::polja())->map(fn ($o, $p) => "{$p} — {$o}")->implode(', ') . '.')
                                ->rows(8)
                                ->visible(fn (Get $get): bool => (bool) $get('izmena_teksta'))
                                ->live(onBlur: true),
                        ])
                        ->columnSpan(1),
                ]),
            ])
            // Подразумевано „Пошаљи" се замењује дугметом које прво тражи потврду са бројем
            // прималаца — масовно слање не сме да оде једним непажљивим кликом.
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Откажи')
            ->extraModalFooterActions([
                Action::make('potvrdiSlanje')
                    ->label(fn (array $mountedActions): string => 'Пошаљи ('
                        . static::primaociIzPodataka($mountedActions[0]->getRawData())->count() . ')')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalIcon('heroicon-o-paper-airplane')
                    ->modalHeading(fn (array $mountedActions): string => 'Послати мејл на '
                        . static::primaociIzPodataka($mountedActions[0]->getRawData())->count() . ' адреса?')
                    ->modalDescription('Мејлови одлазе у наредним минутима и слање се не може опозвати.')
                    ->modalSubmitActionLabel('Да, пошаљи')
                    ->modalCancelActionLabel('Не')
                    ->action(function (array $mountedActions, Action $action): void {
                        $data = $mountedActions[0]->getRawData();
                        $primaoci = static::primaociIzPodataka($data);
                        $naslov = trim((string) ($data['naslov'] ?? ''));
                        $tekst = trim((string) ($data['tekst'] ?? ''));

                        if ($primaoci->isEmpty() || $naslov === '' || $tekst === '') {
                            Notification::make()
                                ->title('Слање није покренуто')
                                ->body($primaoci->isEmpty()
                                    ? 'Изабраној групи не припада ниједан корисник са мејл адресом.'
                                    : 'Наслов и текст мејла не смеју бити празни.')
                                ->danger()
                                ->send();

                            $action->halt();
                        }

                        $broj = app(OpsteObavestenje::class)->posalji($primaoci, $naslov, $tekst);

                        Notification::make()
                            ->title('Обавештење се шаље')
                            ->body("Мејл за {$broj} прималаца је стављен у ред за слање и одлази у наредним минутима.")
                            ->success()
                            ->send();
                    })
                    ->cancelParentActions(),
            ]);
    }

    /**
     * Примаоци само за изабрани начин — поља осталих начина се игноришу, чак и ако су
     * пре промене избора била попуњена.
     *
     * @param  array<int, string>  $uloge
     * @param  array<int, int|string>  $organi
     * @param  array<int, int|string>  $korisnici
     * @return Collection<int, User>
     */
    public static function primaociZa(?string $nacin, array $uloge, array $organi, array $korisnici): Collection
    {
        $servis = app(OpsteObavestenje::class);

        return match ($nacin) {
            self::NACIN_ULOGA => $servis->primaoci(uloge: $uloge),
            self::NACIN_ORGANI => $servis->primaoci(organi: $organi),
            self::NACIN_KORISNICI => $servis->primaoci(korisnici: $korisnici),
            default => collect(),
        };
    }

    /**
     * @return Collection<int, User>
     */
    protected static function primaociIzForme(Get $get): Collection
    {
        return static::primaociZa($get('nacin'), $get('uloge') ?? [], $get('organi') ?? [], $get('korisnici') ?? []);
    }

    /**
     * Из необрађених података родитељске акције (дугме за потврду је угнежђена акција).
     *
     * @return Collection<int, User>
     */
    protected static function primaociIzPodataka(array $data): Collection
    {
        return static::primaociZa($data['nacin'] ?? null, $data['uloge'] ?? [], $data['organi'] ?? [], $data['korisnici'] ?? []);
    }

    protected static function opisPrimalaca(Collection $primaoci): HtmlString
    {
        if ($primaoci->isEmpty()) {
            return new HtmlString('<strong>Нема прималаца.</strong>');
        }

        $imena = $primaoci->take(self::IMENA_U_PREGLEDU)->map(fn (User $u): string => e($u->name))->implode(', ');
        $ostalo = $primaoci->count() - self::IMENA_U_PREGLEDU;

        return new HtmlString(
            '<strong>Прималаца: ' . $primaoci->count() . '</strong><br>'
            . $imena . ($ostalo > 0 ? " и још {$ostalo}" : '')
        );
    }

    protected static function pregledMejla(string $naslov, string $tekst, ?User $primalac): HtmlString
    {
        if ($primalac) {
            $servis = app(OpsteObavestenje::class);
            $naslov = $servis->popuni($naslov, $primalac);
            $tekst = $servis->popuni($tekst, $primalac);
        }

        return new HtmlString(
            '<div style="font-weight:600;margin-bottom:.5rem">' . e($naslov) . '</div>'
            . '<div style="border-top:1px solid rgba(127,127,127,.3);padding-top:.5rem;line-height:1.5">' . nl2br(e($tekst)) . '</div>'
        );
    }
}
