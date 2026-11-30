<?php

namespace App\Enums;

enum RequirementKind: string
{
    case Requirement = 'requirement';
    case Deliverable = 'deliverable';
    case Constraint = 'constraint';
}
