<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * Hasta qué mensaje de un ticket ha leído un usuario (ver Ticket::marcarLeidoPor()).
 */
class TicketLectura extends Model
{
    protected $table = 'ticket_lecturas';

    protected $fillable = [
        'ticket_id',
        'user_id',
        'ultimo_mensaje_id',
        'leido_en',
    ];

    protected $casts = [
        'leido_en' => 'datetime',
    ];

    /**
     * Da por leídos todos los tickets existentes (p. ej. para un administrador recién dado de alta).
     */
    public static function marcarTodoLeidoPor(User $user): void
    {
        $ahora = now();

        DB::transaction(function () use ($user, $ahora) {
            self::where('user_id', $user->id)->delete();

            self::query()->insertUsing(
                ['ticket_id', 'user_id', 'ultimo_mensaje_id', 'leido_en', 'created_at', 'updated_at'],
                TicketMensaje::query()
                    ->selectRaw('ticket_id, ?, MAX(id), ?, ?, ?', [$user->id, $ahora, $ahora, $ahora])
                    ->groupBy('ticket_id'),
            );
        });
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
