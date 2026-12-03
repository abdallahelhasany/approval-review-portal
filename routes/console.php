<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('approvals:flag-overdue')->everyFifteenMinutes()->withoutOverlapping();
