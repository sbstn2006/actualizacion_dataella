<?php

use Database\Migrations\Support\MigrationSafety;
use Database\Migrations\Support\MigrationSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/Support/MigrationSafety.php';
require_once __DIR__.'/Support/MigrationSchema.php';

return new class extends Migration
{
    public function up(): void
    {
        MigrationSchema::createOrValidate('project_comments', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->integer('user_id')->nullable();
            $table->text('body');
            $table->timestamps();

            $table->foreign('user_id', 'project_comments_user_fk')
                ->references('id')->on('users')->nullOnDelete();
            $table->index(['project_id', 'created_at'], 'project_comments_project_created_idx');
        });
    }

    public function down(): void
    {
        MigrationSafety::assertTableCanBeDropped('project_comments');
        Schema::dropIfExists('project_comments');
    }
};
