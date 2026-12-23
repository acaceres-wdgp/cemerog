<?php

namespace App\Http\Controllers\Modules;

use App\Actions\Farmacia\SellMedications;
use App\Http\Controllers\Controller;
use App\Models\CashShift;
use App\Models\User;
use App\Support\DashboardPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Inicio: the summary of the day, from the database */
class InicioController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $dashboard = new DashboardPresenter($user);

        return Inertia::render('inicio/index', [
            'greeting' => $dashboard->greeting(),
            'date_label' => $dashboard->dateLabel(),
            'stats' => $dashboard->stats(),
            'latest_attentions' => $dashboard->latestAttentions(),
            'appointments' => $user->can('module.citas.access') ? $dashboard->appointments() : [],
            // Venta de medicamentos: charged in the user's own open shift
            'pharmacy' => $user->can(SellMedications::PERMISSION)
                ? ['shift_open' => ($shift = CashShift::current()) !== null && $shift->canCollect($user)]
                : null,
        ]);
    }
}
