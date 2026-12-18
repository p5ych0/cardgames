<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Input;

enum InputType: string
{
    case Text = 'text';
    case Integer = 'integer';
    case Boolean = 'boolean';
    case Choice = 'choice';
    case Choices = 'choices';
}
