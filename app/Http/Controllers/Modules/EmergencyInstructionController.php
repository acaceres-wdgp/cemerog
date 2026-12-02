<?php

namespace App\Http\Controllers\Modules;

use App\Http\Controllers\Controller;
use App\Models\Emergency;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Emergencia › «Instrucciones del doctor»: a doctor adds one */
class EmergencyInstructionController extends Controller
{
    public function store(Request $request, Emergency $emergency): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->doctor === null, 403);

        $data = $request->validate(
            ['text' => ['required', 'string', 'max:2000']],
            [
                'text.required' => 'Escribe la instrucción.',
                'text.max' => 'La instrucción no puede pasar de 2000 caracteres.',
            ],
        );
        if (! $emergency->isActive()) {
            throw ValidationException::withMessages(['text' => 'Esta emergencia ya terminó; no se agregan instrucciones.']);
        }

        $emergency->instructions()->create([
            'text' => trim($data['text']),
            'source' => 'emergencia',
            'created_by' => $user->id,
        ]);
        Toast::success('Instrucción agregada. El equipo de Emergencia la verá en la ficha.');

        return back();
    }
}
