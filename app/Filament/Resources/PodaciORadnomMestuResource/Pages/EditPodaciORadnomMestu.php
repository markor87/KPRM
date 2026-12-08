<?php

namespace App\Filament\Resources\PodaciORadnomMestuResource\Pages;

use App\Filament\Actions\PosaljiObavestenjeAction;
use Filament\Actions\DeleteAction;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Throwable;
use App\Filament\Resources\PodaciORadnomMestuResource;
use App\Models\PodaciORadnomMestu;
use App\Models\SifarnikKodoviGradova;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Locked;
use Spatie\Activitylog\Models\Activity;

class EditPodaciORadnomMestu extends EditRecord
{
    protected static string $resource = PodaciORadnomMestuResource::class;

    /**
     * Чување и `afterSave()` (где иде sync места рада) морају да буду у истој
     * трансакцији — иначе пад sync-а оставља сачуван запис са старим местима рада.
     */
    protected ?bool $hasDatabaseTransactions = true;

    #[Locked]
    public array $oldRelationships = [];

    public array $mestaRadaData = [];

    #[Locked]
    public ?string $previousUrl = null;

    /**
     * Отисак записа у тренутку отварања форме. Служи за оптимистичко закључавање:
     * ако се отисак у бази у међувремену промени, значи да је неко други сачувао
     * измене и чување се зауставља уместо да их тихо прегази.
     */
    #[Locked]
    public ?string $ucitanaVerzija = null;

    protected function getHeaderActions(): array
    {
        return [
            PosaljiObavestenjeAction::make(),
            DeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->record]);
    }

    public function updatedData($value, $key): void
    {
        if (preg_match('/^mestaRada\.[^.]+\.sifarnik_kodovi_gradova_id$/', $key)) {
            $parts = explode('.', $key);
            $itemKey = $parts[1];

            if ($value) {
                $grad = SifarnikKodoviGradova::find($value);
                $this->data['mestaRada'][$itemKey]['region']    = $grad?->region;
                $this->data['mestaRada'][$itemKey]['oblast']    = $grad?->oblast;
                $this->data['mestaRada'][$itemKey]['kod_grada'] = $grad?->kod_grada;
            } else {
                $this->data['mestaRada'][$itemKey]['region']    = null;
                $this->data['mestaRada'][$itemKey]['oblast']    = null;
                $this->data['mestaRada'][$itemKey]['kod_grada'] = null;
            }
        }
    }

    /**
     * Обрада података пре чувања
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        // Читај директно из form state (јер је поље dehydrated(false))
        $this->mestaRadaData = $this->data['mestaRada'] ?? [];

        // Уклони из data array ако постоји
        unset($data['mestaRada']);

        return $data;
    }

    /**
     * Sačuvaj stare vrednosti many-to-many relacija kada se stranica učita
     */
    public function mount(int | string $record): void
    {
        parent::mount($record);

        $this->previousUrl = url()->previous();
        $this->ucitanaVerzija = $this->trenutnaVerzija();

        // Сачувај старе вредности belongsToMany релација (за лог измена у afterSave).
        // ВАЖНО: користимо ЕКСПЛИЦИТНУ листу релација, а НЕ рефлексију преко свих
        // метода модела — рефлексија би позвала и деструктивне методе без параметара
        // (нпр. forceDelete()/delete()/restore() из SoftDeletes trait-а), што је
        // брисало запис на само отварање edit странице.
        foreach (['mestaRada', 'oblastiRada'] as $relationName) {
            try {
                $relation = $this->record->{$relationName}();

                if ($relation instanceof BelongsToMany) {
                    $this->oldRelationships[$relationName] = $this->record->{$relationName}
                        ->pluck($this->getRelationDisplayColumn($relation))
                        ->toArray();
                }
            } catch (Throwable $e) {
                Log::warning('Greška pri učitavanju relacije u EditPodaciORadnomMestu::mount', [
                    'relation' => $relationName,
                    'record_id' => $this->record->id ?? null,
                    'error' => $e->getMessage(),
                ]);
                continue;
            }
        }
    }

    /**
     * Оптимистичко закључавање: ако је неко други сачувао измене док је ова форма била
     * отворена, заустави чување уместо да прегазимо туђи рад. Нема правог закључавања
     * записа — сукоб се открива тек при чувању, па нема брава које остају да висе.
     */
    protected function beforeSave(): void
    {
        $verzijaUBazi = $this->trenutnaVerzija();

        if ($this->ucitanaVerzija === null
            || $verzijaUBazi === null
            || $verzijaUBazi === $this->ucitanaVerzija) {
            return;
        }

        Notification::make()
            ->warning()
            ->title('Измене нису сачуване')
            ->body($this->porukaOSukobu())
            ->persistent()
            ->send();

        $this->halt(shouldRollbackDatabaseTransaction: true);
    }

    /**
     * Ко је и када последњи мењао запис — за поруку о сукобу.
     */
    private function porukaOSukobu(): string
    {
        $poslednja = Activity::query()
            ->where('subject_type', $this->record->getMorphClass())
            ->where('subject_id', $this->record->getKey())
            ->latest('id')
            ->first();

        $ko = $poslednja?->causer?->name;
        $kada = $poslednja?->created_at
            ?->timezone(config('app.display_timezone'))
            ->format('H:i');

        $detalj = ($ko && $kada)
            ? "Запис је у међувремену изменио корисник {$ko} у {$kada}."
            : 'Запис је у међувремену изменио други корисник.';

        return "{$detalj} Освежите страницу да видите нову верзију, па поновите своје измене — "
            . 'у супротном би туђе измене биле обрисане.';
    }

    /**
     * Отисак тренутног стања записа у бази — свих 88 колона плус везана места рада
     * са бројем извршилаца. Табела `podaci_o_radnom_mestu` нема `updated_at` колону
     * (модел ради са `$timestamps = false`), па се верзија рачуна из самих података.
     */
    private function trenutnaVerzija(): ?string
    {
        $zapis = PodaciORadnomMestu::withTrashed()
            ->whereKey($this->record->getKey())
            ->first();

        if ($zapis === null) {
            return null;
        }

        $mesta = $zapis->mestaRada()
            ->orderBy('sifarnik_kodovi_gradova.id')
            ->get()
            ->map(fn ($mesto): string => $mesto->getKey() . ':' . ($mesto->pivot->broj_izvrsilaca ?? ''))
            ->implode(',');

        return md5(json_encode($zapis->getAttributes()) . '|' . $mesta);
    }

    /**
     * Logiraj promene many-to-many relacija nakon snimanja
     */
    protected function afterSave(): void
    {
        // Прво сачувај mestaRada релацију са pivot подацима
        if (isset($this->mestaRadaData)) {
            $syncData = [];

            foreach ($this->mestaRadaData as $mesto) {
                if (isset($mesto['sifarnik_kodovi_gradova_id']) && $mesto['sifarnik_kodovi_gradova_id']) {
                    $grad = SifarnikKodoviGradova::find($mesto['sifarnik_kodovi_gradova_id']);
                    $syncData[$mesto['sifarnik_kodovi_gradova_id']] = [
                        'broj_izvrsilaca' => $mesto['broj_izvrsilaca'] ?? 1,
                        'region'          => $grad?->region,
                        'oblast'          => $grad?->oblast,
                        'kod_grada'       => $grad?->kod_grada,
                    ];
                }
            }

            // Sync са pivot подацима
            $this->record->mestaRada()->sync($syncData);
        }

        // Затим логирај промене
        foreach ($this->oldRelationships as $relationName => $oldValues) {
            try {
                $relation = $this->record->{$relationName}();

                // Učitaj nove vrednosti sa nazivima
                $newValues = $this->record->{$relationName}()
                    ->pluck($this->getRelationDisplayColumn($relation))
                    ->toArray();

                // Uporedi i logiraj ako ima promena
                if ($oldValues != $newValues) {
                    $oldNames = array_values($oldValues);
                    $newNames = array_values($newValues);

                    // Konvertuj array u string za prikaz
                    $oldNamesString = implode(', ', $oldNames);
                    $newNamesString = implode(', ', $newNames);

                    activity('podaci_o_radnom_mestu')
                        ->performedOn($this->record)
                        ->causedBy(auth()->user())
                        ->withProperties([
                            'relation' => $relationName,
                            'old' => [$relationName => $oldNamesString],
                            'attributes' => [$relationName => $newNamesString],
                        ])
                        ->tap(function ($activity) {
                            $activity->ip_address = request()->ip();
                        })
                        ->log('Ažurirana ' . $this->getRelationLabel($relationName));
                }
            } catch (Throwable $e) {
                Log::warning('Greška pri logiranju relacije u EditPodaciORadnomMestu::afterSave', [
                    'relation' => $relationName,
                    'record_id' => $this->record->id ?? null,
                    'error' => $e->getMessage(),
                ]);
                continue;
            }
        }

        // Нова полазна верзија (после sync-а места рада), да поновно чување исте
        // отворене форме не пријави сукоб са сопственим изменама
        $this->ucitanaVerzija = $this->trenutnaVerzija();
    }

    /**
     * Odredi kolonu za prikaz naziva relacije (mesto, organ, itd.)
     */
    protected function getRelationDisplayColumn($relation): string
    {
        $relatedModel = $relation->getRelated();
        $tableName = $relatedModel->getTable();

        // Mapiranje tabela na njihove display kolone
        $displayColumns = [
            'sifarnik_kodovi_gradova' => 'grad',
            'sifarnik_organi' => 'organ',
            'sifarnik_zvanje' => 'zvanje',
        ];

        return $displayColumns[$tableName] ?? 'name';
    }

    /**
     * Odredi label za relaciju u logu
     */
    protected function getRelationLabel(string $relationName): string
    {
        $labels = [
            'mestaRada' => 'mesta rada',
            'organi' => 'organi',
            'zvanja' => 'zvanja',
        ];

        return $labels[$relationName] ?? $relationName;
    }
}
