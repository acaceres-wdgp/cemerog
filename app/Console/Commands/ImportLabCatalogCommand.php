<?php

namespace App\Console\Commands;

use App\Models\LabTest;
use App\Models\LabTestParameter;
use App\Models\StudyCategory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * Loads the analyses the clinic does into the laboratory catalog, once,
 * without price (the clinic sets prices). Analyses already there (same
 * code or name) are skipped, so running it again is safe.
 */
class ImportLabCatalogCommand extends Command
{
    protected $signature = 'cemerog:import-lab-catalog
        {file? : JSON con categories y tests (por defecto database/data/laboratorio-inicial.json)}
        {--dry-run : Mostrar lo que haría sin guardar nada}';

    protected $description = 'Carga el catálogo de análisis de laboratorio de la clínica';

    public function handle(): int
    {
        $file = $this->argument('file') ?? database_path('data/laboratorio-inicial.json');

        try {
            [$categories, $tests] = $this->read($file);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        if ($dryRun) {
            $this->warn('Simulación: no se guardará nada.');
        }

        $existingCategories = StudyCategory::where('kind', 'laboratorio')->pluck('name')->map(fn (string $n) => $this->key($n))->flip();
        $existingNames = LabTest::pluck('name')->map(fn (string $n) => $this->key($n))->flip();
        $existingCodes = LabTest::pluck('code')->map(fn (string $c) => mb_strtoupper($c))->flip();
        $newCategories = 0;
        $created = 0;
        $skipped = [];

        DB::transaction(function () use ($categories, $tests, $existingCategories, $existingNames, $existingCodes, $dryRun, &$newCategories, &$created, &$skipped) {
            $position = (int) StudyCategory::where('kind', 'laboratorio')->max('position');
            foreach ($categories as $name) {
                if ($existingCategories->has($this->key($name))) {
                    continue;
                }
                $existingCategories->put($this->key($name), true);
                $newCategories++;
                if (! $dryRun) {
                    StudyCategory::create(['kind' => 'laboratorio', 'name' => $name, 'position' => ++$position]);
                }
            }

            foreach ($tests as $t) {
                if ($existingNames->has($this->key($t['name'])) || $existingCodes->has(mb_strtoupper($t['code']))) {
                    $skipped[] = "{$t['code']} · {$t['name']}";

                    continue;
                }
                $existingNames->put($this->key($t['name']), true);
                $existingCodes->put(mb_strtoupper($t['code']), true);
                $created++;
                if ($dryRun) {
                    continue;
                }

                $test = LabTest::create([
                    'code' => $t['code'],
                    'name' => $t['name'],
                    'category' => $t['category'],
                    'preparation' => $t['preparation'] ?? null,
                    'price' => 0,
                    'is_active' => true,
                ]);
                foreach (array_values($t['parameters']) as $i => $p) {
                    $text = $p['result_type'] === 'texto';
                    $test->parameters()->create([
                        'position' => $i + 1,
                        'name' => $p['name'],
                        'result_type' => $p['result_type'],
                        'unit' => $text ? null : ($p['unit'] ?? null),
                        'min' => $text ? null : ($p['min'] ?? null),
                        'max' => $text ? null : ($p['max'] ?? null),
                        'female_min' => $text ? null : ($p['female_min'] ?? null),
                        'female_max' => $text ? null : ($p['female_max'] ?? null),
                        'normal_text' => $text && ($p['normal_text'] ?? null) !== null ? mb_strtoupper($p['normal_text']) : null,
                    ]);
                }
            }
        });

        $this->info("Categorías creadas: {$newCategories}");
        $this->info("Análisis creados: {$created}");
        $this->info('Ya existían: '.count($skipped));
        foreach ($skipped as $line) {
            $this->line("  - {$line}");
        }
        if ($created > 0) {
            $this->newLine();
            $this->warn('Los análisis nuevos quedan con precio RD$0.00: pon sus precios en Administración › Catálogo de análisis.');
        }

        return self::SUCCESS;
    }

    /**
     * @return array{0: list<string>, 1: list<array<string, mixed>>}
     */
    private function read(string $file): array
    {
        $raw = is_readable($file) ? file_get_contents($file) : false;
        $data = $raw !== false ? json_decode($raw, true) : null;
        if (! is_array($data)) {
            throw new RuntimeException("No se puede leer el archivo {$file}.");
        }

        $validator = Validator::make($data, [
            'categories' => ['required', 'array', 'min:1'],
            'categories.*' => ['required', 'string', 'max:40', 'distinct'],
            'tests' => ['required', 'array', 'min:1'],
            'tests.*.code' => ['required', 'string', 'max:20', 'distinct'],
            'tests.*.name' => ['required', 'string', 'max:150', 'distinct'],
            'tests.*.category' => ['required', 'string', Rule::in((array) ($data['categories'] ?? []))],
            'tests.*.preparation' => ['nullable', 'string', 'max:500'],
            'tests.*.parameters' => ['required', 'array', 'min:1', 'max:60'],
            'tests.*.parameters.*.name' => ['required', 'string', 'max:150'],
            'tests.*.parameters.*.result_type' => ['required', Rule::in(['numerico', 'texto'])],
            'tests.*.parameters.*.unit' => ['nullable', 'string', 'max:30'],
            'tests.*.parameters.*.min' => ['nullable', 'numeric'],
            'tests.*.parameters.*.max' => ['nullable', 'numeric'],
            'tests.*.parameters.*.female_min' => ['nullable', 'numeric'],
            'tests.*.parameters.*.female_max' => ['nullable', 'numeric'],
            'tests.*.parameters.*.normal_text' => ['nullable', 'string', 'max:60'],
        ]);

        $validator->after(function ($validator) use ($data): void {
            foreach ((array) $data['tests'] as $i => $test) {
                foreach ((array) ($test['parameters'] ?? []) as $j => $parameter) {
                    foreach (LabTestParameter::boundsOutOfOrder((array) $parameter) as $field) {
                        $validator->errors()->add("tests.{$i}.parameters.{$j}.{$field}", 'El máximo es menor que el mínimo.');
                    }
                }
            }
        });

        if ($validator->fails()) {
            $errors = collect($validator->errors()->messages())->map(function (array $messages, string $key) use ($data): string {
                $name = preg_match('/^tests\.(\d+)/', $key, $m) ? ($data['tests'][(int) $m[1]]['name'] ?? '') : '';

                return trim("{$name} ({$key}): {$messages[0]}");
            });

            throw new RuntimeException("El archivo tiene errores, no se cargó nada:\n".$errors->implode("\n"));
        }

        /** @var list<string> $categories */
        $categories = array_values($data['categories']);
        /** @var list<array<string, mixed>> $tests */
        $tests = array_values($data['tests']);

        return [$categories, $tests];
    }

    private function key(string $name): string
    {
        return Str::lower((string) preg_replace('/\s+/u', ' ', trim($name)));
    }
}
