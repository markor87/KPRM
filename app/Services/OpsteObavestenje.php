<?php

namespace App\Services;

use App\Mail\ObavestenjeMail;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

/**
 * Опште обавештење групи корисника (нпр. „Истиче рок за попуњавање"). Мејлови иду у ред
 * чекања (queue) — за стотину и више прималаца слање у самом захтеву би трајало предуго
 * и SMTP би могао да га прекине. Шаље их позадински процес `queue:work`.
 */
class OpsteObavestenje
{
    /**
     * Поља која се у наслову и тексту замењују подацима сваког примаоца посебно.
     *
     * @return array<string, string> [поље => опис]
     */
    public static function polja(): array
    {
        return [
            '{ime_korisnika}' => 'име и презиме примаоца',
            '{organ}' => 'орган примаоца',
        ];
    }

    /**
     * Унија свих избора: корисници са изабраним улогама, корисници изабраних органа и
     * појединачно изабрани. Сваки корисник само једном.
     *
     * @param  array<int, string>  $uloge  називи улога
     * @param  array<int, int|string>  $organi
     * @param  array<int, int|string>  $korisnici
     * @return Collection<int, User>
     */
    public function primaoci(array $uloge = [], array $organi = [], array $korisnici = []): Collection
    {
        if ($uloge === [] && $organi === [] && $korisnici === []) {
            return collect();
        }

        return User::query()
            ->with('organ')
            ->whereNotNull('email')
            ->where(function ($q) use ($uloge, $organi, $korisnici): void {
                if ($uloge !== []) {
                    $q->orWhereHas('roles', fn ($r) => $r->whereIn('name', $uloge));
                }

                if ($organi !== []) {
                    $q->orWhereIn('organ_id', array_map('intval', $organi));
                }

                if ($korisnici !== []) {
                    $q->orWhereIn('id', array_map('intval', $korisnici));
                }
            })
            ->orderBy('name')
            ->get();
    }

    public function popuni(string $tekst, User $korisnik): string
    {
        return strtr($tekst, [
            '{ime_korisnika}' => (string) $korisnik->name,
            '{organ}' => (string) $korisnik->organ?->organ,
        ]);
    }

    /**
     * Ставља у ред по један мејл сваком примаоцу, са пољима попуњеним за њега. Аутоматска
     * порука — без адресе за одговор.
     *
     * @return int број мејлова стављених у ред
     */
    public function posalji(Collection $primaoci, string $naslov, string $tekst): int
    {
        foreach ($primaoci as $primalac) {
            Mail::to($primalac->email)->queue(new ObavestenjeMail(
                $this->popuni($naslov, $primalac),
                $this->popuni($tekst, $primalac),
            ));
        }

        if ($primaoci->isNotEmpty()) {
            activity('obavestenja')
                ->causedBy(auth()->user())
                ->withProperties([
                    'naslov' => $naslov,
                    'tekst' => $tekst,
                    'broj_primalaca' => $primaoci->count(),
                    'primaoci' => $primaoci->pluck('email')->all(),
                ])
                ->tap(fn ($activity) => $activity->ip_address = request()->ip())
                ->log('Послато опште обавештење');
        }

        return $primaoci->count();
    }
}
