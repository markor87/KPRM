<?php

namespace App\Services;

use App\Mail\ObavestenjeMail;
use App\Models\OrganPristup;
use App\Models\PodaciORadnomMestu;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Мејл корисницима радног места о уоченој грешци у подацима — пре исправке (молба за
 * сагласност) или после ње. Сагласност се даје одговором на мејл, апликација је не прати.
 */
class ObavestenjeOIspravci
{
    /**
     * Custom Shield дозвола (config/filament-shield.php, кључ obavestenja_o_ispravkama):
     * шаблони обавештења и слање. Додељује се у „Улоге → измени → Остало".
     */
    public const PERMISSION = 'ObavestenjaOIspravkama';

    /**
     * Поља која се у наслову и тексту шаблона замењују подацима радног места.
     *
     * @return array<string, string> [поље => опис]
     */
    public static function polja(): array
    {
        return [
            '{organ}' => 'назив органа',
            '{id_radnog_mesta}' => 'ID радног места',
            '{naziv_radnog_mesta}' => 'назив радног места',
        ];
    }

    public static function smeKorisnik(?User $korisnik = null): bool
    {
        $korisnik ??= auth()->user();

        return $korisnik instanceof User && $korisnik->can(self::PERMISSION);
    }

    /**
     * Корисници који виде радно место: из његовог органа и из надређених органа којима је
     * тај орган изричито додељен (organ_pristupi) — иста правила као OrganFilterService,
     * само обрнуто. Ко нема дозволу прегледа радних места кроз улогу, не види га ни он.
     *
     * @return Collection<int, User>
     */
    public function primaoci(PodaciORadnomMestu $radnoMesto): Collection
    {
        $organ = (int) $radnoMesto->organ;

        $organi = OrganPristup::query()
            ->where('podredjeni_organ_id', $organ)
            ->pluck('nadredjeni_organ_id')
            ->map(fn ($id): int => (int) $id)
            ->push($organ)
            ->unique()
            ->all();

        return User::query()
            ->whereIn('organ_id', $organi)
            ->whereNotNull('email')
            ->orderBy('name')
            ->get()
            ->filter(fn (User $u): bool => $u->can('View:PodaciORadnomMestu') || $u->can('ViewAny:PodaciORadnomMestu'))
            ->values();
    }

    public function popuni(string $tekst, PodaciORadnomMestu $radnoMesto): string
    {
        return strtr($tekst, [
            '{organ}' => (string) $radnoMesto->organRelation?->organ,
            '{id_radnog_mesta}' => (string) $radnoMesto->getKey(),
            '{naziv_radnog_mesta}' => (string) $radnoMesto->naziv_radnog_mesta,
        ]);
    }

    /**
     * Шаље сваком примаоцу посебан мејл — да корисници не виде адресе једни других.
     *
     * @param  array<int, int|string>  $primaociIds
     * @return array{poslato: array<int, string>, neuspelo: array<int, string>}
     */
    public function posalji(PodaciORadnomMestu $radnoMesto, array $primaociIds, string $naslov, string $tekst, string $odgovorNa): array
    {
        // Само међу онима који стварно виде радно место — вредност из форме се не узима на веру.
        $primaoci = $this->primaoci($radnoMesto)->whereIn('id', array_map('intval', $primaociIds));

        $poslato = [];
        $neuspelo = [];

        foreach ($primaoci as $primalac) {
            try {
                Mail::to($primalac->email)->send(new ObavestenjeMail($naslov, $tekst, $odgovorNa));
                $poslato[] = $primalac->email;
            } catch (Throwable $e) {
                report($e);
                $neuspelo[] = $primalac->email;
            }
        }

        if ($poslato !== [] || $neuspelo !== []) {
            activity('obavestenja')
                ->performedOn($radnoMesto)
                ->causedBy(auth()->user())
                ->withProperties([
                    'naslov' => $naslov,
                    'tekst' => $tekst,
                    'odgovor_na' => $odgovorNa,
                    'poslato' => $poslato,
                    'neuspelo' => $neuspelo,
                ])
                ->tap(fn ($activity) => $activity->ip_address = request()->ip())
                ->log('Послато обавештење о исправци');
        }

        return ['poslato' => $poslato, 'neuspelo' => $neuspelo];
    }
}
