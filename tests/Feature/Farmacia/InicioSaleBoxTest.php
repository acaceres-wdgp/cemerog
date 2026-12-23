<?php

use App\Models\User;

/**
 * Inicio shows the medicine sale box to whoever can sell, and says whether
 * their own cash shift is open to charge.
 */
test('the sale box: only for whoever can sell, with the own shift', function () {
    $secretaria = User::factory()->create();
    $secretaria->assignRole('secretaria');
    $medico = User::factory()->create();
    $medico->assignRole('medico');
    $admin = User::factory()->create();
    $admin->assignRole('administrador');

    $this->actingAs($medico)->get('/inicio')->assertInertia(fn ($page) => $page->where('pharmacy', null));
    $this->actingAs($secretaria)->get('/inicio')->assertInertia(fn ($page) => $page->where('pharmacy', ['shift_open' => false]));

    $this->actingAs($secretaria)->post('/caja/turno', ['opening_amount' => 100000])->assertSessionHasNoErrors();
    $this->actingAs($secretaria)->get('/inicio')->assertInertia(fn ($page) => $page->where('pharmacy', ['shift_open' => true]));
    // An administrator may charge in anyone's shift
    $this->actingAs($admin)->get('/inicio')->assertInertia(fn ($page) => $page->where('pharmacy', ['shift_open' => true]));
});
