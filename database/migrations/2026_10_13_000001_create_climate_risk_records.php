<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('climate_observations', function (Blueprint $table) { $table->id(); $table->foreignId('region_id')->constrained()->cascadeOnDelete(); $table->foreignId('dataset_id')->constrained()->cascadeOnDelete(); $table->date('observed_on'); $table->enum('period_type',['daily'])->default('daily'); $table->decimal('mean_temperature_c',7,3)->nullable(); $table->decimal('maximum_temperature_c',7,3)->nullable(); $table->decimal('minimum_temperature_c',7,3)->nullable(); $table->boolean('hot_day')->nullable(); $table->enum('quality_flag',['verified','estimated','missing'])->default('verified'); $table->timestamps(); $table->unique(['region_id','dataset_id','observed_on','period_type']); $table->index(['region_id','observed_on']); });
        Schema::create('predictions', function (Blueprint $table) { $table->id(); $table->foreignId('region_id')->constrained()->cascadeOnDelete(); $table->foreignId('model_version_id')->nullable()->constrained()->nullOnDelete(); $table->string('target'); $table->date('prediction_start'); $table->date('prediction_end'); $table->decimal('probability',6,5)->nullable(); $table->enum('risk_category',['low','moderate','high','unavailable'])->default('unavailable'); $table->text('uncertainty')->nullable(); $table->json('input_summary')->nullable(); $table->json('service_response')->nullable(); $table->enum('status',['completed','unavailable','failed'])->default('unavailable'); $table->timestamps(); });
        Schema::create('reports', function (Blueprint $table) { $table->id(); $table->foreignId('user_id')->constrained()->cascadeOnDelete(); $table->foreignId('region_id')->nullable()->constrained()->nullOnDelete(); $table->json('filters'); $table->string('file_path')->nullable(); $table->enum('format',['pdf','csv']); $table->enum('status',['queued','ready','failed'])->default('queued'); $table->timestamp('generated_at')->nullable(); $table->timestamps(); });
        Schema::create('audit_logs', function (Blueprint $table) { $table->id(); $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); $table->string('action'); $table->string('auditable_type')->nullable(); $table->unsignedBigInteger('auditable_id')->nullable(); $table->json('metadata')->nullable(); $table->string('ip_address',45)->nullable(); $table->timestamp('created_at')->useCurrent(); $table->index(['auditable_type','auditable_id']); });
        Schema::create('jobs', function (Blueprint $table) { $table->id(); $table->string('queue')->index(); $table->longText('payload'); $table->unsignedTinyInteger('attempts'); $table->unsignedInteger('reserved_at')->nullable(); $table->unsignedInteger('available_at'); $table->unsignedInteger('created_at'); });
        Schema::create('cache', function (Blueprint $table) { $table->string('key')->primary(); $table->mediumText('value'); $table->integer('expiration'); });
        Schema::create('cache_locks', function (Blueprint $table) { $table->string('key')->primary(); $table->string('owner'); $table->integer('expiration'); });
    }
    public function down(): void { foreach (['cache_locks','cache','jobs','audit_logs','reports','predictions','climate_observations'] as $table) { Schema::dropIfExists($table); } }
};
