<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Leído / no leído: el último mensaje de cada ticket que ha visto cada usuario.
 * Un ticket está "no leído" para un usuario si tiene mensajes de otros posteriores.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_lecturas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('tickets')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('ultimo_mensaje_id')->default(0);
            $table->timestamp('leido_en')->nullable();
            $table->timestamps();

            $table->unique(['ticket_id', 'user_id']);
        });

        // Lo que ya existía al instalar esto se da por leído, para no marcar todo el histórico.
        $ahora = now();
        $ultimoMensaje = DB::table('ticket_mensajes')
            ->selectRaw('ticket_id, MAX(id) AS ultimo_id')
            ->groupBy('ticket_id');

        // Clientes: sus propios tickets.
        DB::table('ticket_lecturas')->insertUsing(
            ['ticket_id', 'user_id', 'ultimo_mensaje_id', 'leido_en', 'created_at', 'updated_at'],
            DB::table('tickets')
                ->joinSub($ultimoMensaje, 'um', 'um.ticket_id', '=', 'tickets.id')
                ->select('tickets.id', 'tickets.user_id', 'um.ultimo_id')
                ->selectRaw('?, ?, ?', [$ahora, $ahora, $ahora]),
        );

        // Administradores: todos los tickets.
        DB::table('ticket_lecturas')->insertUsing(
            ['ticket_id', 'user_id', 'ultimo_mensaje_id', 'leido_en', 'created_at', 'updated_at'],
            DB::table('tickets')
                ->joinSub($ultimoMensaje, 'um', 'um.ticket_id', '=', 'tickets.id')
                ->crossJoin('users')
                ->where('users.rol', 'admin')
                ->select('tickets.id', 'users.id', 'um.ultimo_id')
                ->selectRaw('?, ?, ?', [$ahora, $ahora, $ahora]),
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_lecturas');
    }
};
