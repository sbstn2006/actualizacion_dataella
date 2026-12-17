<?php

namespace App\Enums;

enum ProjectActionCode: string
{
    case RequirementsCreate = 'projects.requirements.create';
    case CommentsCreate = 'projects.comments.create';
    case AttachmentsUpload = 'projects.attachments.upload';
}
