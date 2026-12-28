<?php

namespace LHDev\LotoRo\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LotoRoTotal extends Model
{
    protected $table = 'lotoro_totals';

    protected $fillable = ['draw_id', 'total_prize'];

    protected $casts = ['total_prize' => 'float'];

    public $timestamps = false;

    public function draw(): BelongsTo
    {
        return $this->belongsTo(LotoRoDraw::class, 'draw_id');
    }
}
