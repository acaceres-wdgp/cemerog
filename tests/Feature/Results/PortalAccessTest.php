<?php

use App\Models\ResultAccessCode;
use App\Models\ResultAccessLog;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    $this->caja = portalStaff('caja');
    $this->patient = portalPatient();
    $this->account = portalAccount($this->patient, $this->caja, ['laboratorio', 'imagen']);
    $this->code = portalCode($this->account, $this->caja);
});

test('the access page is public and ?c= only fills in the code', function () {
    $this->get('/resultados?c=CMG-ABCD-2345')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('portal/acceso')
            ->where('prefill', 'CMG-ABCD-2345')
            ->where('locked', false)
        );

    $this->get('/resultados/mis-resultados')->assertRedirect('/resultados');
});

test('the code alone opens the results', function () {
    portalLogin('cmg abcd 2345')->assertRedirect('/resultados/mis-resultados');

    expect(session('portal.code_id'))->toBe(ResultAccessCode::first()->id)
        ->and(ResultAccessCode::first()->last_used_at)->not->toBeNull()
        ->and(ResultAccessLog::where('event', 'login_ok')->count())->toBe(1);
    $this->get('/resultados/mis-resultados')->assertOk();
});

test('a birth date sent by an old page is ignored', function () {
    $this->post('/resultados/acceso', ['code' => $this->code, 'birth_date' => '01/01/2000'])
        ->assertRedirect('/resultados/mis-resultados');
});

test('the session id is regenerated on entering', function () {
    $this->get('/resultados');
    $before = session()->getId();

    portalLogin($this->code);

    expect(session()->getId())->not->toBe($before);
});

test('a code that does not exist gives a generic error and counts the attempt', function () {
    portalLogin('CMG-ZZZZ-ZZZZ')
        ->assertRedirect()
        ->assertSessionHas('inertia.flash_data.access_error', ['type' => 'datos', 'remaining' => 4]);
    portalLogin('CMG-ZZZZ-ZZZY')
        ->assertSessionHas('inertia.flash_data.access_error', ['type' => 'datos', 'remaining' => 3]);

    expect(session('portal.code_id'))->toBeNull()
        ->and(ResultAccessLog::where('event', 'login_fail')->count())->toBe(2);
});

test('five wrong codes lock the access from that IP for 15 minutes', function () {
    foreach (['ZZZZZZZA', 'ZZZZZZZB', 'ZZZZZZZC', 'ZZZZZZZD'] as $wrong) {
        portalLogin($wrong);
    }
    portalLogin('ZZZZZZZE')->assertSessionHas('inertia.flash_data.access_error.type', 'bloqueado');

    // Not even a right code enters from there
    portalLogin($this->code)->assertSessionHas('inertia.flash_data.access_error.type', 'bloqueado');
    expect(session('portal.code_id'))->toBeNull()
        ->and(ResultAccessLog::where('event', 'locked')->count())->toBeGreaterThan(0);
    $this->get('/resultados')->assertInertia(fn ($page) => $page->where('locked', true));

    // Another IP is not affected
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9']);
    portalLogin($this->code)->assertRedirect('/resultados/mis-resultados');
});

test('the lock ends after 15 minutes', function () {
    foreach (['A', 'B', 'C', 'D', 'E'] as $last) {
        portalLogin("ZZZZZZZ{$last}");
    }
    portalLogin($this->code)->assertSessionHas('inertia.flash_data.access_error.type', 'bloqueado');

    $this->travel(16)->minutes();
    portalLogin($this->code)->assertRedirect('/resultados/mis-resultados');
});

test('an expired or revoked code does not enter and says so', function () {
    ResultAccessCode::first()->update(['expires_at' => now()->subDay()]);

    portalLogin($this->code)
        ->assertSessionHas('inertia.flash_data.access_error', [
            'type' => 'vencido',
            'date' => now()->subDay()->format('d/m/Y'),
        ]);

    ResultAccessCode::first()->update(['expires_at' => now()->addDays(10), 'revoked_at' => now()]);
    portalLogin($this->code)->assertSessionHas('inertia.flash_data.access_error', [
        'type' => 'revocado',
        'date' => now()->format('d/m/Y'),
    ]);
    expect(session('portal.code_id'))->toBeNull();
});

test('an incomplete code is not an attempt', function () {
    portalLogin('CMG-ABCD')
        ->assertSessionHas('inertia.flash_data.access_error', ['type' => 'incompleto']);

    portalLogin('CMG-ZZZZ-ZZZZ')
        ->assertSessionHas('inertia.flash_data.access_error.remaining', 4);
});

test('the session ends after 15 minutes without use', function () {
    portalLogin($this->code);

    $this->travel(14)->minutes();
    $this->get('/resultados/mis-resultados')->assertOk();
    $this->travel(14)->minutes();
    $this->get('/resultados/mis-resultados')->assertOk();

    $this->travel(16)->minutes();
    $this->get('/resultados/mis-resultados')->assertRedirect('/resultados');
    expect(session('portal.code_id'))->toBeNull();
});

test('a code revoked while in session closes it', function () {
    portalLogin($this->code);
    ResultAccessCode::first()->update(['revoked_at' => now()]);

    $this->get('/resultados/mis-resultados')->assertRedirect('/resultados');
});

test('salir ends the portal session', function () {
    portalLogin($this->code);

    $this->post('/resultados/salir')->assertRedirect('/resultados');
    $this->get('/resultados/mis-resultados')->assertRedirect('/resultados');
});

test('the portal is not cached nor indexed, and robots.txt keeps crawlers out', function () {
    $response = $this->get('/resultados');
    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow');

    portalLogin($this->code);
    expect($this->get('/resultados/mis-resultados')->headers->get('Cache-Control'))->toContain('no-store');

    expect(file_get_contents(public_path('robots.txt')))->toContain('Disallow: /resultados');
});

test('a logged-in staff member does not enter the portal without the code', function () {
    $this->actingAs($this->caja)->get('/resultados/mis-resultados')->assertRedirect('/resultados');
});
