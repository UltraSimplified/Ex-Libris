<?php

namespace App\Support\Widgets;

/**
 * How much of each event a widget shows, and how big. A class on the
 * widget rather than a template of its own, so every template has them
 * all.
 */
enum WidgetDensity: string
{
    case Compact = 'compact';
    case Concise = 'concise';
    case Detailed = 'detailed';
    case Large = 'large';
    case Elegant = 'elegant';

    public function label(): string
    {
        return match ($this) {
            self::Compact => 'Compact',
            self::Concise => 'Concise',
            self::Detailed => 'Detailed',
            self::Large => 'Large',
            self::Elegant => 'Elegant',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Compact => 'One line each: date, title and a button. For sidebars and footers.',
            self::Concise => 'A small picture beside the date, title and venue.',
            self::Detailed => 'Cards with the picture, category, date and time, price and a button.',
            self::Large => 'Big pictures with the title and date laid over them.',
            self::Elegant => 'A calendar headed by month: the day, a few words about each event and its picture to the side.',
        };
    }
}
