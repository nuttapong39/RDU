<?php

namespace App\Criteria\Respiratory;

use App\Criteria\Assessment;
use App\Criteria\VisitNote;

/** The criteria of one disease group. It reads the visit and nothing else: no database, no other group's result. */
interface DiseaseCriteria
{
    public function assess(VisitNote $note): Assessment;
}
