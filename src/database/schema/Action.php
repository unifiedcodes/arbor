<?php

namespace Arbor\database\schema;

enum Action: string
{
    case CREATE = 'create';
    case CREATE_IF_NOT_EXISTS = 'createIfNotExists';
    case CREATE_TEMPORARY = 'createTemporary';
    case ALTER = 'alter';
    case DROP = 'drop';
    case DROP_IF_EXISTS = 'dropIfExists';
    case TRUNCATE = 'truncate';
    case RENAME = 'rename';
}
