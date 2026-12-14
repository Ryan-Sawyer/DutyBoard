<?php

namespace App\Enums;

/** How a checklist item is answered. */
enum ChecklistItemType: string
{
    /** Pass, Fail, or N/A. A Fail needs a note. */
    case PassFail = 'pass_fail';

    /** A number, such as an oxygen cylinder's PSI or the fuel level. */
    case Number = 'number';

    /** A short piece of text, such as a seal number. */
    case Text = 'text';

    public function label(): string
    {
        return match ($this) {
            self::PassFail => 'Pass / Fail / N/A',
            self::Number => 'Number',
            self::Text => 'Text',
        };
    }
}
