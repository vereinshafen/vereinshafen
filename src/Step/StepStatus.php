<?php

namespace Vereinshafen\Core\Step;

enum StepStatus: string
{
    case Working = 'working'; // steps are left, call again
    case Done = 'done';
    case Failed = 'failed';   // the step threw; the next call repeats it
    case Busy = 'busy';       // another request holds the lease
}
