<?php

namespace Database\Seeders;

use App\Enums\ProjectActionCode;
use App\Enums\RecordStatus;
use App\Models\Module;
use App\Models\ModuleAction;
use Illuminate\Database\Seeder;

class ProjectModuleSeeder extends Seeder
{
    public function run(): void
    {
        $module = Module::query()->updateOrCreate(
            ['code' => Module::PROJECTS_CODE],
            [
                'name' => 'Proyectos Dataella',
                'description' => 'Gestión de proyectos, requerimientos y seguimiento Kanban.',
                'status' => RecordStatus::Active,
            ],
        );

        foreach ([
            ProjectActionCode::RequirementsCreate->value => [
                'name' => 'Crear requerimientos',
                'description' => 'Permite enviar requerimientos a los proyectos de la empresa.',
            ],
            ProjectActionCode::CommentsCreate->value => [
                'name' => 'Agregar comentarios',
                'description' => 'Permite participar en la conversación de los proyectos.',
            ],
            ProjectActionCode::AttachmentsUpload->value => [
                'name' => 'Cargar archivos',
                'description' => 'Permite cargar archivos privados a los proyectos.',
            ],
        ] as $code => $details) {
            ModuleAction::query()->updateOrCreate(
                [
                    'module_id' => $module->getKey(),
                    'code' => $code,
                ],
                [
                    ...$details,
                    'status' => RecordStatus::Active,
                ],
            );
        }
    }
}
