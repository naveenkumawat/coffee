<?php

namespace App\Services\Edge;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class EdgeRuntimeService
{
    public function boot(?string $path = null): string
    {
        $file = $path ?? database_path('edge-runtime.sqlite');
        if (! File::exists($file)) {
            File::put($file, '');
        }

        config(['database.connections.edge' => [
            'driver' => 'sqlite',
            'database' => $file,
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]]);
        DB::purge('edge');

        if (! Schema::connection('edge')->hasTable('runtime_events')) {
            Schema::connection('edge')->create('runtime_events', function ($table): void {
                $table->id();
                $table->string('event_id', 36)->unique();
                $table->string('type', 40);
                $table->json('payload')->nullable();
                $table->string('status', 24)->default('pending');
                $table->timestamps();
            });
        }

        return $file;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{event_id: string, duplicated: bool}
     */
    public function persist(string $type, array $payload, ?string $eventId = null): array
    {
        $eventId ??= (string) Str::uuid();
        $existing = DB::connection('edge')->table('runtime_events')->where('event_id', $eventId)->first();
        if ($existing !== null) {
            return ['event_id' => $eventId, 'duplicated' => true];
        }
        DB::connection('edge')->table('runtime_events')->insert([
            'event_id' => $eventId,
            'type' => $type,
            'payload' => json_encode($payload),
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return ['event_id' => $eventId, 'duplicated' => false];
    }

    public function ack(string $eventId): void
    {
        DB::connection('edge')->table('runtime_events')->where('event_id', $eventId)->update([
            'status' => 'acked',
            'updated_at' => now(),
        ]);
    }

    /**
     * @return list<object>
     */
    public function pending(): array
    {
        return DB::connection('edge')->table('runtime_events')->where('status', 'pending')->orderBy('id')->get()->all();
    }
}
