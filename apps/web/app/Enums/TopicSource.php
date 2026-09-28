<?php

namespace App\Enums;

/**
 * Asal topik (B6.7): dari agenda, terdeteksi AI, atau dibuat manual di editor.
 */
enum TopicSource: string
{
    case Agenda = 'agenda';
    case Detected = 'detected';
    case Manual = 'manual';
}
