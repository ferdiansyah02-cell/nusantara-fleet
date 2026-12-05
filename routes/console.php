<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('app:send-return-reminders')->everyFiveMinutes();
