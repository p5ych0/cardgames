<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

enum TableOperation: string
{
    case Join = 'join';
    case Leave = 'leave';
    case Ready = 'ready';
    case Unready = 'unready';
    case Start = 'start';
    case Act = 'act';
    case ReadyNext = 'ready-next';
    case Disconnect = 'disconnect';
    case Reconnect = 'reconnect';
    case Expire = 'expire';
    case Cancel = 'cancel';
    case Settle = 'settle';
    case Close = 'close';
    case Revoke = 'revoke';
}
