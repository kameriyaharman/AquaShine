<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('crm:reminders')->dailyAt('09:30')->withoutOverlapping();
