<?php

use App\Domains\Entity\Models\Entity;
use App\Enums\AITokenType;
use App\Enums\StatusEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;

return new class extends Migration
{
    private const KEY = 'gemini-3.1-flash-lite';

    private const TITLE = 'Gemini 3.1 Flash-Lite Low cost, high volume, fast responses';

    public function up(): void
    {
        $entity = Entity::query()->firstOrCreate(
            ['key' => self::KEY],
            [
                'engine'         => 'gemini',
                'title'          => self::TITLE,
                'selected_title' => self::TITLE,
                'status'         => StatusEnum::ENABLED->value,
            ]
        );

        $entity->tokens()->firstOrCreate(
            ['entity_id' => $entity->id],
            ['type' => AITokenType::WORD]
        );

        Cache::forget('entities');
    }

    public function down(): void
    {
        $entity = Entity::query()->where('key', self::KEY)->first();

        if ($entity) {
            $entity->tokens()->delete();
            $entity->delete();
        }

        Cache::forget('entities');
    }
};
