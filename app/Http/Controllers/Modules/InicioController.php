<?php

namespace App\Http\Controllers\Modules;

use App\Http\Controllers\Controller;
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
        ]);
    }
}
