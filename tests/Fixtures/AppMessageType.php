<?php

namespace Tests\Fixtures;

enum AppMessageType: string
{
    case Email = 'Email';
    case Note = 'Note';
    case Chat = 'Chat';
    case WhatsApp = 'WhatsApp';
}
