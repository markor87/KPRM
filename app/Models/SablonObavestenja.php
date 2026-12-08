<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Шаблон мејла. Врста одређује где се нуди и која поља се попуњавају:
 * - уз радно место: дугме на радном месту, поља радног места (ObavestenjeOIspravci);
 * - опште: слање групи корисника са листе шаблона, поља примаоца (OpsteObavestenje).
 */
class SablonObavestenja extends Model
{
    public const VRSTA_RADNO_MESTO = 'radno_mesto';

    public const VRSTA_OPSTE = 'opste';

    protected $table = 'sabloni_obavestenja';

    protected $fillable = [
        'naziv',
        'vrsta',
        'naslov',
        'tekst',
        'odgovor_na',
    ];

    protected static function booted(): void
    {
        // Опште обавештење је аутоматска порука — адреса за одговор не сме да остане ни
        // кад се шаблон уз радно место накнадно пребаци у опште.
        static::saving(function (self $sablon): void {
            if ($sablon->jeOpste()) {
                $sablon->odgovor_na = null;
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public static function vrste(): array
    {
        return [
            self::VRSTA_RADNO_MESTO => 'Уз радно место',
            self::VRSTA_OPSTE => 'Опште обавештење',
        ];
    }

    public function scopeVrsta(Builder $query, string $vrsta): Builder
    {
        return $query->where('vrsta', $vrsta);
    }

    public function jeOpste(): bool
    {
        return $this->vrsta === self::VRSTA_OPSTE;
    }
}
