<?php

namespace Tests\Fixtures;

enum AppTicketEventType: string
{
    case TicketOpened = 'TicketOpened';
    case MessageReceived = 'MessageReceived';
    case MessageSent = 'MessageSent';
    case DraftCreated = 'DraftCreated';
    case DraftGenerationRequested = 'DraftGenerationRequested';
    case DraftSent = 'DraftSent';
    case TriageCompleted = 'TriageCompleted';
    case StatusChanged = 'StatusChanged';
    case PriorityChanged = 'PriorityChanged';
    case Assigned = 'Assigned';
    case Tagged = 'Tagged';
    case ParseFailed = 'ParseFailed';
    case InternalNoteCreated = 'InternalNoteCreated';
    case InternalNoteUpdated = 'InternalNoteUpdated';
    case InternalNoteDeleted = 'InternalNoteDeleted';
    case Escalated = 'Escalated';
}
