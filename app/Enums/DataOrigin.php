<?php

namespace App\Enums;

enum DataOrigin: string
{
    case Document = 'document';
    case User = 'user';
    case AiSuggestion = 'ai_suggestion';
}
