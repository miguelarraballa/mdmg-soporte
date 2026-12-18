<?php

namespace Tests\Feature;

use App\Enums\Rol;
use App\Filament\Portal\Resources\Tickets\Pages\ListTickets as ListTicketsPortal;
use App\Filament\Portal\Resources\Tickets\Pages\ViewTicket as ViewTicketPortal;
use App\Filament\Portal\Resources\Tickets\TicketResource;
use App\Filament\Resources\Tickets\Pages\ListTickets;
use App\Filament\Resources\Tickets\Pages\ViewTicket;
use App\Filament\Widgets\TicketsPorEstado;
use App\Models\Servicio;
use App\Models\Ticket;
use App\Models\User;
use App\Services\TicketService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TicketLecturaTest extends TestCase
{
    use RefreshDatabase;

    private Servicio $servicio;

    private User $cliente;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->servicio = Servicio::create(['nombre' => 'Hosting', 'activo' => true]);
        $this->cliente = User::factory()->create(['rol' => Rol::Cliente, 'activo' => true]);
        $this->cliente->servicios()->attach($this->servicio);
        $this->admin = User::factory()->create(['rol' => Rol::Admin, 'activo' => true]);
    }

    private function crearTicket(User $autor): Ticket
    {
        return TicketService::crear(
            cliente: $this->cliente,
            servicio: $this->servicio,
            asunto: 'La web no carga',
            mensaje: '<p>Error 500</p>',
            autor: $autor,
        );
    }

    public function test_un_ticket_nuevo_del_cliente_esta_no_leido_para_el_admin_pero_no_para_el_cliente(): void
    {
        $ticket = $this->crearTicket($this->cliente);

        $this->assertTrue($ticket->estaNoLeidoPor($this->admin));
        $this->assertFalse($ticket->estaNoLeidoPor($this->cliente));
    }

    public function test_un_ticket_abierto_por_el_admin_esta_no_leido_para_el_cliente(): void
    {
        $ticket = $this->crearTicket($this->admin);

        $this->assertTrue($ticket->estaNoLeidoPor($this->cliente));
        $this->assertFalse($ticket->estaNoLeidoPor($this->admin));
    }

    public function test_una_respuesta_nueva_vuelve_a_marcarlo_como_no_leido(): void
    {
        $ticket = $this->crearTicket($this->cliente);
        $ticket->marcarLeidoPor($this->admin);
        $this->assertFalse($ticket->estaNoLeidoPor($this->admin));

        TicketService::responder($ticket, '<p>Sigue sin cargar</p>', $this->cliente);

        $this->assertTrue($ticket->estaNoLeidoPor($this->admin));

        // Responder uno mismo no deja su propio mensaje como no leído.
        TicketService::responder($ticket, '<p>Lo miramos</p>', $this->admin);
        $this->assertTrue($ticket->estaNoLeidoPor($this->cliente));
        $this->assertSame(1, Ticket::noLeidosPor($this->cliente)->count());
    }

    public function test_cada_admin_lleva_su_propia_lectura(): void
    {
        $otroAdmin = User::factory()->create(['rol' => Rol::Admin, 'activo' => true]);
        $ticket = $this->crearTicket($this->cliente);

        $ticket->marcarLeidoPor($this->admin);

        $this->assertFalse($ticket->estaNoLeidoPor($this->admin));
        $this->assertTrue($ticket->estaNoLeidoPor($otroAdmin));
    }

    public function test_abrir_el_detalle_en_el_admin_lo_marca_como_leido(): void
    {
        $ticket = $this->crearTicket($this->cliente);
        Filament::setCurrentPanel('admin');
        $this->actingAs($this->admin);

        Livewire::test(ListTickets::class)
            ->assertCanSeeTableRecords([$ticket])
            ->filterTable('no_leidos')
            ->assertCanSeeTableRecords([$ticket]);

        Livewire::test(ViewTicket::class, ['record' => $ticket->getRouteKey()])->assertOk();

        $this->assertFalse($ticket->estaNoLeidoPor($this->admin));

        Livewire::test(ListTickets::class)
            ->filterTable('no_leidos')
            ->assertCanNotSeeTableRecords([$ticket]);
    }

    public function test_abrir_el_detalle_en_el_portal_lo_marca_como_leido(): void
    {
        $ticket = $this->crearTicket($this->admin);
        Filament::setCurrentPanel('portal');
        $this->actingAs($this->cliente);

        $this->assertSame('1', TicketResource::getNavigationBadge());

        Livewire::test(ListTicketsPortal::class)->assertCanSeeTableRecords([$ticket]);
        Livewire::test(ViewTicketPortal::class, ['record' => $ticket->getRouteKey()])->assertOk();

        $this->assertFalse($ticket->estaNoLeidoPor($this->cliente));
        $this->assertNull(TicketResource::getNavigationBadge());
    }

    public function test_el_widget_cuenta_los_no_leidos_del_admin(): void
    {
        $this->crearTicket($this->cliente);
        $this->crearTicket($this->cliente);
        Filament::setCurrentPanel('admin');
        $this->actingAs($this->admin);

        Livewire::test(TicketsPorEstado::class)
            ->assertSee('No leídos')
            ->assertSee('2 tickets con mensajes nuevos');
    }

    public function test_un_admin_nuevo_empieza_con_todo_leido(): void
    {
        $ticket = $this->crearTicket($this->cliente);
        $nuevoAdmin = User::factory()->create(['rol' => Rol::Admin, 'activo' => true]);

        $this->assertFalse($ticket->estaNoLeidoPor($nuevoAdmin));

        // Los mensajes posteriores a su alta sí le aparecen como no leídos.
        TicketService::responder($ticket, '<p>¿Alguna novedad?</p>', $this->cliente);
        $this->assertTrue($ticket->estaNoLeidoPor($nuevoAdmin));
    }

    public function test_un_cliente_ascendido_a_admin_empieza_con_todo_leido(): void
    {
        $ticket = $this->crearTicket($this->cliente);
        $otro = User::factory()->create(['rol' => Rol::Cliente, 'activo' => true]);

        $otro->update(['rol' => Rol::Admin]);

        $this->assertFalse($ticket->estaNoLeidoPor($otro));
    }
}
