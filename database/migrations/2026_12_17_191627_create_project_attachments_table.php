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
        MigrationSchema::createOrValidate('project_attachments', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_requirement_id')->nullable()->constrained()->nullOnDelete();
            $table->integer('uploaded_by_user_id')->nullable();
            $table->enum('file_kind', ['project', 'work', 'process_diagram', 'requirement']);
            $table->string('stored_path', 255);
            $table->string('original_name', 255);
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('size_bytes');
            $table->timestamps();

            $table->foreign('uploaded_by_user_id', 'project_attachments_uploaded_by_user_fk')
                ->references('id')->on('users')->nullOnDelete();
            $table->index(['project_id', 'file_kind'], 'project_attachments_project_kind_idx');
            $table->index('project_requirement_id', 'project_attachments_requirement_idx');
        });
    }

    public function down(): void
    {
        MigrationSafety::assertTableCanBeDropped('project_attachments');
        Schema::dropIfExists('project_attachments');
    }
};
