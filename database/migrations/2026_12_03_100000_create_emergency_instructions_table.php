<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «Instrucciones del doctor» become a list: the one given when the patient is
 * sent from Consulta and the ones doctors add in Emergencia, each with its
 * author and time. The single text of each emergency moves to the list.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('emergency_instructions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('emergency_id')->constrained('emergencies')->cascadeOnDelete();
            $table->text('text');
            // consulta: given when sent from Consulta; emergencia: added in the room
            $table->string('source', 20)->default('emergencia');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['emergency_id', 'created_at']);
        });

        DB::table('emergencies')->whereNotNull('doctor_instructions')->orderBy('id')
            ->each(function (object $e): void {
                $author = DB::table('doctors')->where('id', $e->doctor_id)->value('user_id') ?? $e->created_by;
                DB::table('emergency_instructions')->insert([
                    'emergency_id' => $e->id,
                    'text' => $e->doctor_instructions,
                    'source' => 'consulta',
                    'created_by' => $author,
                    'created_at' => $e->arrived_at,
                    'updated_at' => $e->arrived_at,
                ]);
            });

        Schema::table('emergencies', function (Blueprint $table) {
            $table->dropColumn('doctor_instructions');
        });
    }

    public function down(): void
    {
        Schema::table('emergencies', function (Blueprint $table) {
            $table->text('doctor_instructions')->nullable()->after('reason');
        });

        // Back to one text: the instructions of each emergency, oldest first
        DB::table('emergency_instructions')->orderBy('emergency_id')->orderBy('created_at')->orderBy('id')
            ->get()->groupBy('emergency_id')
            ->each(function ($rows, $emergencyId): void {
                DB::table('emergencies')->where('id', $emergencyId)
                    ->update(['doctor_instructions' => $rows->pluck('text')->implode("\n\n")]);
            });

        Schema::dropIfExists('emergency_instructions');
    }
};
