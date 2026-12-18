<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection(config('catalog.connection'));
        if ($db->getDriverName() !== 'mysql') {
            return;
        }
        $schema = $db->getSchemaBuilder();
        foreach (['category_content', 'products_landing_content'] as $name) {
            if (! $schema->hasTable($name)) {
                $schema->create($name, function (Blueprint $table) use ($name): void {
                    $table->string('field_key', 64);
                    $table->text('value')->nullable();
                    $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
                    if ($name === 'category_content') {
                        $table->integer('category_id');
                        $table->foreign('category_id')->references('id')->on('category')->cascadeOnDelete();
                        $table->primary(['category_id', 'field_key']);
                    } else {
                        $table->primary('field_key');
                    }
                });
            }
        }
        $db->table('products_landing_content')->insertOrIgnore([
            ['field_key' => 'products_landing_introduction', 'value' => 'Comprehensive range of general and automotive electronic components, including EMC, magnetic, transformer, and wireless power solutions, engineered for high efficiency and reliable performance.'],
            ['field_key' => 'products_landing_hero_image_alt', 'value' => 'Superworld Product Portfolio'],
        ]);
    }

    public function down(): void
    {
        // Imported content must survive rollbacks.
    }
};
