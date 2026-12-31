<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChartAnalysis extends Model
{
    protected $fillable = [
        'user_id',
        'market_id',
        'signal_id',
        'image_url',
        'image_type',
        'detected_symbol',
        'timeframe',
        'direction',
        'execution',
        'strategy',
        'entry',
        'stop_loss',
        'tp1',
        'tp2',
        'take_profit',
        'risk_reward',
        'confidence',
        'headline',
        'entry_reason',
        'key_observations',
        'chart_annotations',
        'analysis_breakdown',
        'risk_warning',
        'model_used',
        'user_note',
    ];

    protected $casts = [
        'entry' => 'float',
        'stop_loss' => 'float',
        'tp1' => 'float',
        'tp2' => 'float',
        'take_profit' => 'float',
        'risk_reward' => 'float',
        'confidence' => 'integer',
        'key_observations' => 'array',
        'chart_annotations' => 'array',
        'analysis_breakdown' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function market(): BelongsTo
    {
        return $this->belongsTo(Market::class);
    }

    public function signal(): BelongsTo
    {
        return $this->belongsTo(Signal::class);
    }
}
