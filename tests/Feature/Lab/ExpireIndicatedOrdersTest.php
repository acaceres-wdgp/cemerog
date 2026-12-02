<?php

use App\Actions\Img\CreateImagingOrders;
use App\Actions\Lab\CreateLabOrder;
use App\Models\Doctor;
use App\Models\ImagingOrder;
use App\Models\ImagingStudy;
use App\Models\LabOrder;
use App\Models\LabTest;
use App\Models\Patient;
use App\Models\Specialty;
use App\Models\User;
use Database\Seeders\ImagingCatalogSeeder;
use Database\Seeders\LabCatalogSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;

/**
 * Studies «Indicados» from Consulta that the patient never did (never
 * billed) expire after 30 days and leave the queues; billed ones never do.
 */
beforeEach(function () {
    $this->seed(LabCatalogSeeder::class);
    $this->seed(ImagingCatalogSeeder::class);
    $this->medico = User::factory()->create();
    $this->medico->assignRole('medico');
    $this->doctor = Doctor::factory()->create([
        'user_id' => $this->medico->id, 'specialty_id' => Specialty::factory()->create()->id, 'is_active' => true,
    ]);
    $this->patient = Patient::factory()->create();
});

afterEach(fn () => Carbon::setTestNow());

function labOrderOn(string $date, $test, string $origin = 'consulta'): LabOrder
{
    Carbon::setTestNow(Carbon::parse($date, 'America/Santo_Domingo'));
    $order = app(CreateLabOrder::class)->handle(
        $test->patient, $origin, ['doctor_id' => $test->doctor->id], [LabTest::where('code', '130')->value('id')], null, $test->medico,
    );
    Carbon::setTestNow();

    return $order;
}

test('an indicated order older than 30 days expires; a recent one does not', function () {
    $old = labOrderOn('2026-10-01 10:00', $this);
    $recent = labOrderOn('2026-11-20 10:00', $this);
    Carbon::setTestNow(Carbon::parse('2026-12-02 00:15', 'America/Santo_Domingo'));
    [$oldImg] = app(CreateImagingOrders::class)->handle(
        $this->patient, 'consulta', ['doctor_id' => $this->doctor->id], [ImagingStudy::where('code', 'I-02')->value('id')], null, $this->medico,
    );
    $oldImg->update(['ordered_at' => now()->subDays(31)]);

    $this->artisan('cemerog:expire-indicated-orders')
        ->expectsOutputToContain('Órdenes indicadas vencidas: 2')
        ->assertSuccessful();

    expect($old->fresh()->status)->toBe('vencida')
        ->and($old->fresh()->cancel_reason)->toBe('El paciente no se realizó el estudio en 30 días.')
        ->and($recent->fresh()->status)->toBe('ordenada')
        ->and(ImagingOrder::sole()->status)->toBe('vencida');
});

test('billed orders and those of an emergency or a stay never expire', function () {
    $billed = labOrderOn('2026-10-01 10:00', $this);
    $billed->update(['status' => 'facturada']);
    $emergency = labOrderOn('2026-10-01 10:00', $this, 'emergencia');
    Carbon::setTestNow(Carbon::parse('2026-12-02 00:15', 'America/Santo_Domingo'));

    $this->artisan('cemerog:expire-indicated-orders')->assertSuccessful();

    expect($billed->fresh()->status)->toBe('facturada')
        ->and($emergency->fresh()->status)->toBe('ordenada');
});

test('an expired order leaves the lab queue and can no longer be billed', function () {
    $order = labOrderOn('2026-10-01 10:00', $this);
    Carbon::setTestNow(Carbon::parse('2026-12-02 00:15', 'America/Santo_Domingo'));
    $this->artisan('cemerog:expire-indicated-orders');
    $bio = User::factory()->create();
    $bio->assignRole('bioanalista');

    $this->actingAs($bio)->get('/laboratorio')->assertInertia(fn ($page) => $page->has('orders', 0));
    $this->actingAs($bio)->post("/laboratorio/ordenes/{$order->id}/facturar")->assertSessionHasErrors(['order']);
});

test('it runs every night', function () {
    $events = collect(app(Schedule::class)->events())
        ->map(fn ($e) => $e->command)->implode(' ');

    expect($events)->toContain('cemerog:expire-indicated-orders');
});
