<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Gastos: what the clinic spends, by category (see ADR-035) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->unsignedSmallInteger('position');
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->date('spent_on');
            $table->foreignId('expense_category_id')->constrained()->restrictOnDelete();
            $table->string('description', 200);
            $table->unsignedInteger('amount'); // centavos
            $table->string('payment_method', 20); // efectivo | transferencia | cheque | tarjeta
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->string('payee', 120)->nullable();
            $table->string('reference', 60)->nullable();
            $table->text('note')->nullable();
            // Cash from the register: the withdrawal of the shift
            $table->foreignId('cash_withdrawal_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users');
            $table->string('void_reason', 255)->nullable();
            $table->timestamps();

            $table->index('spent_on');
        });

        $now = now();
        $names = [
            'Nómina', 'Alquiler', 'Servicios (luz, agua, teléfono, internet)', 'Mantenimiento y reparaciones',
            'Limpieza', 'Material de oficina', 'Combustible y transporte', 'Honorarios', 'Publicidad', 'Otros',
        ];
        DB::table('expense_categories')->insert(array_map(fn (string $name, int $i) => [
            'name' => $name, 'position' => $i + 1, 'created_at' => $now, 'updated_at' => $now,
        ], $names, array_keys($names)));
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('expense_categories');
    }
};
