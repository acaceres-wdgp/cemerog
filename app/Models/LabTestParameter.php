<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A parameter of an analysis and its reference value.
 *
 * @property int $id
 * @property int $lab_test_id
 * @property int $position
 * @property string $name
 * @property string $result_type numerico | texto
 * @property string|null $unit
 * @property string|null $min
 * @property string|null $max
 * @property string|null $female_min
 * @property string|null $female_max
 * @property string|null $normal_text
 */
class LabTestParameter extends Model
{
    protected $fillable = ['lab_test_id', 'position', 'name', 'result_type', 'unit', 'min', 'max', 'female_min', 'female_max', 'normal_text'];

    protected function casts(): array
    {
        return ['position' => 'integer'];
    }

    /**
     * The bounds out of order (max below min) of a parameter as sent, e.g.
     * ['max'] or ['female_max']. A missing bound is not compared.
     *
     * @param  array<string, mixed>  $parameter
     * @return list<string>
     */
    public static function boundsOutOfOrder(array $parameter): array
    {
        $out = [];
        foreach (['min' => 'max', 'female_min' => 'female_max'] as $min => $max) {
            $low = $parameter[$min] ?? null;
            $high = $parameter[$max] ?? null;
            if (is_numeric($low) && is_numeric($high) && (float) $high < (float) $low) {
                $out[] = $max;
            }
        }

        return $out;
    }

    /** The range differs for women (female_min/female_max) */
    public function hasSexRanges(): bool
    {
        return $this->result_type === 'numerico' && ($this->female_min !== null || $this->female_max !== null);
    }

    /**
     * The range of a sex (M | F): the women's when it differs.
     *
     * @return array{0: string|null, 1: string|null}
     */
    public function bounds(?string $sex): array
    {
        return $sex === 'F' && $this->hasSexRanges()
            ? [$this->female_min, $this->female_max]
            : [$this->min, $this->max];
    }

    /**
     * «70 – 100 mg/dL», «Menor de 6 mg/L», «NEGATIVO». With a range for
     * women and no sex, both: «H: 13.5 – 17.5 · M: 12 – 15.5 g/dL».
     */
    public function referenceText(?string $sex = null): string
    {
        if ($this->result_type === 'texto') {
            return $this->normal_text ?? '—';
        }

        $unit = $this->unit !== null && $this->unit !== '' ? ' '.$this->unit : '';

        if ($sex === null && $this->hasSexRanges()) {
            return 'H: '.self::range($this->min, $this->max).' · M: '.self::range($this->female_min, $this->female_max).$unit;
        }

        [$min, $max] = $this->bounds($sex);
        $range = self::range($min, $max);

        return $range === '' ? (trim($unit) ?: '—') : $range.$unit;
    }

    /**
     * True when a result is outside the reference of the patient's sex; an
     * empty result is not flagged. With a range for women and no sex, only
     * a result outside both is.
     */
    public function isOutOfRange(?string $value, ?string $sex = null): bool
    {
        $value = trim((string) $value);
        if ($value === '') {
            return false;
        }

        if ($this->result_type === 'texto') {
            return $this->normal_text !== null && mb_strtoupper($value) !== $this->normal_text;
        }

        $number = str_replace(',', '.', $value);
        if (! is_numeric($number)) {
            return false;
        }

        $outside = fn (?string $min, ?string $max): bool => ($min !== null && (float) $number < (float) $min)
            || ($max !== null && (float) $number > (float) $max);

        if ($sex === null && $this->hasSexRanges()) {
            return $outside($this->min, $this->max) && $outside($this->female_min, $this->female_max);
        }

        return $outside(...$this->bounds($sex));
    }

    /** «4.5 – 11», «Hasta 5», «Desde 60» or empty */
    private static function range(?string $min, ?string $max): string
    {
        $min = $min !== null ? self::number($min) : null;
        $max = $max !== null ? self::number($max) : null;

        return match (true) {
            $min !== null && $max !== null => "{$min} – {$max}",
            $max !== null => "Hasta {$max}",
            $min !== null => "Desde {$min}",
            default => '',
        };
    }

    /** 4.500 → 4.5, 100.000 → 100 */
    private static function number(string $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 3, '.', ''), '0'), '.');
    }
}
