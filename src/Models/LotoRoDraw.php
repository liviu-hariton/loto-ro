<?php

namespace LHDev\LotoRo\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class LotoRoDraw extends Model
{
    /**
     * Starting from the 1st of July 2005, the Romanian LEU was denominated.
     * All the values before that date should be divided by 10,000.
     * More info here https://ro.wikipedia.org/wiki/Denominare
     */
    public const string DENOMINATION_DATE = '2005-07-01';
    public const int DENOMINATION_FACTOR = 10000;

    protected $table = 'lotoro_draws';

    protected $fillable = ['draw_type', 'draw_date', 'special', 'numbers'];

    protected $casts = ['special' => 'boolean'];

    public function results(): HasMany
    {
        return $this->hasMany(LotoRoResult::class, 'draw_id');
    }

    public function total(): HasOne
    {
        return $this->hasOne(LotoRoTotal::class, 'draw_id');
    }

    public function getNumbersArrayAttribute(): array
    {
        return explode(',', $this->numbers);
    }

    /**
     * Convert the loaded results and total of an old draw to the current LEU.
     * This changes the loaded models only, do not save them afterwards.
     */
    public function applyDenomination(): static
    {
        if($this->draw_date >= self::DENOMINATION_DATE) {
            return $this;
        }

        foreach($this->results as $result) {
            $result->prize /= self::DENOMINATION_FACTOR;
            $result->report /= self::DENOMINATION_FACTOR;
        }

        if($this->total) {
            $this->total->total_prize /= self::DENOMINATION_FACTOR;
        }

        return $this;
    }
}
