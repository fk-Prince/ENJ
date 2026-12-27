<?php

namespace App\Console\Commands;

use App\Service\QuizService;
use Illuminate\Console\Command;

class SubmitExpiredQuizzes extends Command
{
    protected $signature = 'quizzes:submit-expired';

    protected $description = 'Submit the saved answers of quizzes whose time is over';

    public function handle(QuizService $quizzes): int
    {
        $this->info("Submitted {$quizzes->submitExpired()} quizzes.");

        return self::SUCCESS;
    }
}
