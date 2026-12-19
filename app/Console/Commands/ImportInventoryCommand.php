<?php

namespace App\Console\Commands;

use App\Models\InventoryAdjustment;
use App\Models\InventoryItem;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Loads the inventory of the clinic's previous system into Almacén, once.
 * Products already there (same name) are skipped, so running it again is
 * safe. The data loads as it was: the clinic corrects it afterwards.
 */
class ImportInventoryCommand extends Command
{
    protected $signature = 'cemerog:import-inventory
        {file? : CSV nombre,tipo,precio,cantidad,costo (por defecto database/data/inventario-inicial.csv)}
        {--dry-run : Mostrar lo que haría sin guardar nada}
        {--user= : Usuario que registra el inventario inicial (por defecto el primer administrador)}';

    protected $description = 'Carga el inventario del sistema anterior en Almacén';

    public const NOTE = 'Inventario inicial importado del sistema anterior';

    public function handle(): int
    {
        $file = $this->argument('file') ?? database_path('data/inventario-inicial.csv');

        try {
            $rows = $this->read($file);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $user = $this->option('user')
            ? User::where('username', $this->option('user'))->first()
            : User::role('administrador')->orderBy('id')->first();
        if ($user === null) {
            $this->error('No se encontró el usuario que registra el inventario.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        if ($dryRun) {
            $this->warn('Simulación: no se guardará nada.');
        }

        $existing = InventoryItem::pluck('name')->map(fn (string $n) => $this->key($n))->flip();
        $created = 0;
        $skipped = 0;
        $warnings = [];

        DB::transaction(function () use ($rows, $existing, $user, $dryRun, &$created, &$skipped, &$warnings) {
            foreach ($rows as $row) {
                if ($existing->has($this->key($row['name']))) {
                    $skipped++;

                    continue;
                }
                $existing->put($this->key($row['name']), true);
                $created++;
                $warnings = [...$warnings, ...$this->warningsFor($row)];

                if ($dryRun) {
                    continue;
                }

                $item = InventoryItem::create([
                    'code' => InventoryItem::nextCode($row['kind']),
                    'name' => $row['name'],
                    'kind' => $row['kind'],
                    'price' => $row['price'],
                    'cost' => $row['cost'] > 0 ? $row['cost'] : null,
                    'stock' => $row['stock'],
                    'min_stock' => 0,
                    'is_active' => true,
                ]);

                if ($row['stock'] !== 0) {
                    InventoryAdjustment::create([
                        'inventory_item_id' => $item->id,
                        'stock_before' => 0,
                        'quantity' => $row['stock'],
                        'reason' => 'conteo',
                        'note' => self::NOTE,
                        'created_by' => $user->id,
                    ]);
                }
            }
        });

        $this->info("Productos creados: {$created}");
        $this->info("Ya existían: {$skipped}");

        if ($warnings !== []) {
            $this->newLine();
            $this->warn('Para revisar en Almacén:');
            foreach (collect($warnings)->groupBy(fn (array $w): string => $w[1]) as $reason => $items) {
                $this->newLine();
                $this->line("{$reason} (".count($items).'):');
                foreach ($items as [$name]) {
                    $this->line("  - {$name}");
                }
            }
        }

        return self::SUCCESS;
    }

    /**
     * @return list<array{name: string, kind: string, price: int, cost: int, stock: int}>
     */
    private function read(string $file): array
    {
        if (! is_readable($file)) {
            throw new RuntimeException("No se puede leer el archivo {$file}.");
        }

        $handle = fopen($file, 'r');
        if ($handle === false) {
            throw new RuntimeException("No se puede leer el archivo {$file}.");
        }

        $rows = [];
        $line = 0;
        while (($data = fgetcsv($handle, escape: '')) !== false) {
            $line++;
            if ($line === 1 || $data === [null]) {
                continue;
            }

            [$name, $kind, $price, $stock, $cost] = array_pad(array_map(fn ($v) => trim((string) $v), $data), 5, '');
            $name = (string) preg_replace('/\s+/u', ' ', $name);

            if ($name === '' || ! array_key_exists($kind, InventoryItem::KINDS)
                || ! is_numeric($price) || ! is_numeric($cost) || ! preg_match('/^-?\d+$/', $stock)
                || (float) $price < 0 || (float) $cost < 0) {
                fclose($handle);
                throw new RuntimeException("Línea {$line}: fila inválida (".implode(',', $data).'). No se cargó nada.');
            }

            $rows[] = [
                'name' => $name,
                'kind' => $kind,
                'price' => (int) round((float) $price * 100),
                'cost' => (int) round((float) $cost * 100),
                'stock' => (int) $stock,
            ];
        }
        fclose($handle);

        return $rows;
    }

    /**
     * @param  array{name: string, kind: string, price: int, cost: int, stock: int}  $row
     * @return list<array{0: string, 1: string}>
     */
    private function warningsFor(array $row): array
    {
        $out = [];
        if ($row['price'] === 0) {
            $out[] = [$row['name'], 'Precio 0'];
        } elseif ($row['cost'] > 0 && $row['price'] < $row['cost']) {
            $out[] = [$row['name'], 'Precio menor que el costo'];
        }
        if ($row['cost'] === 0) {
            $out[] = [$row['name'], 'Sin costo'];
        }
        if ($row['stock'] < 0) {
            $out[] = [$row['name'], 'Existencia negativa'];
        }

        return $out;
    }

    private function key(string $name): string
    {
        return Str::lower((string) preg_replace('/\s+/u', ' ', trim($name)));
    }
}
