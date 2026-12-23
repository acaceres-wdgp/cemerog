<?php

namespace App\Http\Controllers\Modules;

use App\Actions\Farmacia\SellMedications;
use App\Http\Controllers\Controller;
use App\Http\Requests\SellMedicationsRequest;
use App\Models\InventoryItem;
use App\Models\User;
use App\Support\Money;
use App\Support\Toast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Venta de medicamentos at the counter, from Inicio (ADR-037) */
class FarmaciaController extends Controller
{
    /** Active medicines with stock and not expired, by name or code */
    public function products(Request $request): JsonResponse
    {
        $q = trim((string) $request->string('q'));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';

        return response()->json(
            InventoryItem::query()
                ->where('kind', 'medicamento')->where('is_active', true)
                ->where('stock', '>', 0)->where('price', '>', 0)
                ->where(fn (Builder $b) => $b->whereNull('expires_on')->orWhereDate('expires_on', '>=', today()))
                ->where(fn (Builder $b) => $b->where('name', 'like', $like)->orWhere('code', 'like', $like))
                ->orderBy('name')->limit(12)->get()
                ->map(fn (InventoryItem $i): array => [
                    'id' => $i->id, 'code' => $i->code, 'name' => $i->name, 'presentation' => $i->presentation,
                    'price' => $i->price, 'stock' => $i->stock, 'expires_on' => $i->expires_on?->toDateString(),
                ])->values()->all(),
        );
    }

    public function sell(SellMedicationsRequest $request, SellMedications $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $receipt = $action->handle($user, $request->validated('buyer'), $request->items(), $request->payments());

        $change = (int) $receipt->payments()->sum('change_given');
        Toast::success('Venta cobrada: '.Money::format($receipt->total).'.'.($change > 0 ? ' Devuelta: '.Money::format($change).'.' : ''));
        // The page offers to print the receipt right away
        Inertia::flash('receipt', ['id' => $receipt->id, 'number' => $receipt->number]);

        return back();
    }
}
