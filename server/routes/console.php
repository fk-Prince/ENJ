<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('files:prune')->daily();
Schedule::command('quizzes:submit-expired')->everyMinute();
