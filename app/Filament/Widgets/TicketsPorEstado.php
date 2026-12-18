<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Tickets\TicketResource;
use App\Models\Ticket;
use App\Models\TicketEstado;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class TicketsPorEstado extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $heading = 'Tickets por estado';

    /**
     * Se actualiza solo cada 5 minutos, sin recargar la página.
     */
    protected ?string $pollingInterval = '300s';

    protected function getStats(): array
    {
        return [$this->statNoLeidos(), ...$this->statsPorEstado()];
    }

    /**
     * Tickets con mensajes que el administrador conectado aún no ha visto.
     */
    private function statNoLeidos(): Stat
    {
        $noLeidos = Ticket::noLeidosPor(auth()->user())->count();

        return Stat::make('No leídos', $noLeidos)
            ->color($noLeidos ? 'danger' : 'gray')
            ->icon('heroicon-o-envelope')
            ->description(match ($noLeidos) {
                0 => 'Estás al día',
                1 => '1 ticket con mensajes nuevos',
                default => "{$noLeidos} tickets con mensajes nuevos",
            })
            ->descriptionIcon($noLeidos ? 'heroicon-m-bell-alert' : 'heroicon-m-check-circle')
            ->url(TicketResource::getUrl('index', [
                'filters' => [
                    'abiertos' => ['isActive' => '0'],
                    'no_leidos' => ['isActive' => '1'],
                ],
            ]));
    }

    /**
     * @return array<int, Stat>
     */
    private function statsPorEstado(): array
    {
        return TicketEstado::query()
            ->where('activo', true)
            ->withCount('tickets')
            ->orderBy('orden')
            ->get()
            ->map(fn (TicketEstado $estado) => Stat::make($estado->nombre, $estado->tickets_count)
                ->color($estado->color())
                ->description($estado->es_cierre ? 'Cerrados' : 'Abiertos')
                ->url(TicketResource::getUrl('index', [
                    'filters' => [
                        'abiertos' => ['isActive' => $estado->es_cierre ? '0' : '1'],
                        'ticket_estado_id' => ['value' => $estado->id],
                    ],
                ])))
            ->all();
    }
}
