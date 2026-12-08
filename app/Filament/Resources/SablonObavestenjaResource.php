<?php

namespace App\Filament\Resources;

use App\Filament\Actions\PosaljiOpsteObavestenjeAction;
use App\Filament\Resources\SablonObavestenjaResource\Pages\ManageSabloniObavestenja;
use App\Models\SablonObavestenja;
use App\Services\ObavestenjeOIspravci;
use App\Services\OpsteObavestenje;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Шаблони мејла — уз радно место (исправка података) и општа обавештења групи
 * корисника. Све иде кроз једну посебну дозволу (ObavestenjeOIspravci::PERMISSION), не
 * кроз дозволе ресурса — зато је ресурс изузет из Shield-а у config/filament-shield.php.
 */
class SablonObavestenjaResource extends Resource
{
    protected static ?string $model = SablonObavestenja::class;

    protected static ?string $slug = 'sabloni-obavestenja';

    protected static string | \UnitEnum | null $navigationGroup = 'Администрација';

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-envelope-open';

    protected static ?string $navigationLabel = 'Шаблони обавештења';

    protected static ?string $modelLabel = 'Шаблон обавештења';

    protected static ?string $pluralModelLabel = 'Шаблони обавештења';

    protected static ?int $navigationSort = 5;

    public static function canViewAny(): bool
    {
        return ObavestenjeOIspravci::smeKorisnik();
    }

    public static function canCreate(): bool
    {
        return ObavestenjeOIspravci::smeKorisnik();
    }

    public static function canEdit(Model $record): bool
    {
        return ObavestenjeOIspravci::smeKorisnik();
    }

    public static function canDelete(Model $record): bool
    {
        return ObavestenjeOIspravci::smeKorisnik();
    }

    public static function canDeleteAny(): bool
    {
        return ObavestenjeOIspravci::smeKorisnik();
    }

    /**
     * Поља која се попуњавају зависе од врсте шаблона.
     */
    public static function opisPolja(?string $vrsta): string
    {
        $polja = $vrsta === SablonObavestenja::VRSTA_OPSTE
            ? OpsteObavestenje::polja()
            : ObavestenjeOIspravci::polja();

        return 'Аутоматски се попуњава: ' . collect($polja)
            ->map(fn (string $opis, string $polje): string => "{$polje} — {$opis}")
            ->implode(', ') . '.';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('naziv')
                    ->label('Назив шаблона')
                    ->helperText('Види се само у апликацији, при избору шаблона.')
                    ->required()
                    ->maxLength(255),
                Select::make('vrsta')
                    ->label('Врста')
                    ->options(SablonObavestenja::vrste())
                    ->default(SablonObavestenja::VRSTA_RADNO_MESTO)
                    ->helperText('Уз радно место — шаље се са радног места. Опште — шаље се групи корисника са ове листе.')
                    ->required()
                    ->native(false)
                    ->live(),
                // Само уз радно место: корисник даје сагласност одговором на мејл. Опште
                // обавештење је аутоматска порука („молимо не одговарајте").
                TextInput::make('odgovor_na')
                    ->label('Одговор стиже на')
                    ->helperText('Када корисник кликне „Одговори", одговор стиже на ову адресу. Препорука: заједничка адреса службе, не лична.')
                    ->email()
                    ->maxLength(255)
                    ->visible(fn (Get $get): bool => $get('vrsta') !== SablonObavestenja::VRSTA_OPSTE)
                    ->required(fn (Get $get): bool => $get('vrsta') !== SablonObavestenja::VRSTA_OPSTE),
                TextInput::make('naslov')
                    ->label('Наслов мејла')
                    ->required()
                    ->maxLength(255),
                Textarea::make('tekst')
                    ->label('Текст мејла')
                    ->helperText(fn (Get $get): string => static::opisPolja($get('vrsta')))
                    ->required()
                    ->rows(12)
                    ->columnSpanFull(),
            ])
            ->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('naziv')
                    ->label('Назив')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('vrsta')
                    ->label('Врста')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => SablonObavestenja::vrste()[$state] ?? (string) $state)
                    ->color(fn (?string $state): string => $state === SablonObavestenja::VRSTA_OPSTE ? 'info' : 'warning'),
                TextColumn::make('naslov')
                    ->label('Наслов мејла')
                    ->searchable()
                    ->limit(60),
                TextColumn::make('odgovor_na')
                    ->label('Одговор стиже на')
                    ->placeholder('— аутоматска порука'),
                TextColumn::make('updated_at')
                    ->label('Измењен')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->defaultSort('naziv')
            ->filters([
                SelectFilter::make('vrsta')
                    ->label('Врста')
                    ->options(SablonObavestenja::vrste()),
            ])
            ->recordActions([
                PosaljiOpsteObavestenjeAction::make(),
                EditAction::make()
                    ->label('Измени')
                    ->modalWidth('3xl'),
                DeleteAction::make()
                    ->label('Обриши'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSabloniObavestenja::route('/'),
        ];
    }
}
