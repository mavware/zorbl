<?php

namespace App\Observers;

use App\Models\ClueEntry;

class ClueEntryObserver
{
    public function saving(ClueEntry $clueEntry): void
    {
        if (! $clueEntry->exists || $clueEntry->isDirty(['clue', 'answer'])) {
            $clueEntry->refreshQualityIssues();
        }
    }
}
