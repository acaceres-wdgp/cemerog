<?php

namespace App\Http\Controllers\Modules;

use App\Http\Controllers\Controller;
use App\Models\ExpenseCategory;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Categories of Gastos: add, rename, reorder and delete if unused */
class ExpenseCategoryController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $name = $this->validName($request);
        ExpenseCategory::create(['name' => $name, 'position' => (int) ExpenseCategory::max('position') + 1]);

        Toast::success("«{$name}» agregada.");

        return back();
    }

    public function update(Request $request, ExpenseCategory $category): RedirectResponse
    {
        $old = $category->name;
        $category->update(['name' => $this->validName($request, $category)]);

        Toast::success("«{$old}» ahora se llama «{$category->name}».");

        return back();
    }

    /** One step up or down in the order */
    public function move(Request $request, ExpenseCategory $category): RedirectResponse
    {
        $direction = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]])['direction'];
        $neighbour = ExpenseCategory::where('position', $direction === 'up' ? '<' : '>', $category->position)
            ->orderBy('position', $direction === 'up' ? 'desc' : 'asc')
            ->first();

        if ($neighbour !== null) {
            DB::transaction(function () use ($category, $neighbour): void {
                $position = $category->position;
                $category->update(['position' => $neighbour->position]);
                $neighbour->update(['position' => $position]);
            });
        }

        return back();
    }

    public function destroy(ExpenseCategory $category): RedirectResponse
    {
        $used = $category->expenses()->count();
        if ($used > 0) {
            throw ValidationException::withMessages(['category' => "«{$category->name}» tiene {$used} ".($used === 1 ? 'gasto' : 'gastos').'. No se puede eliminar.']);
        }
        $category->delete();

        Toast::success("«{$category->name}» eliminada.");

        return back();
    }

    private function validName(Request $request, ?ExpenseCategory $category = null): string
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);

        return $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('expense_categories', 'name')->ignore($category?->id)],
        ], [
            'name.required' => 'Escribe el nombre.',
            'name.unique' => 'Ya existe con ese nombre.',
        ])['name'];
    }
}
