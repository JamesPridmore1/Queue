<?php

namespace App\Command;

use App\Repository\JobRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:job:retry-failed',
    description: 'Retry failed jobs',
)]
class RetryFailedJobsCommand extends Command
{
    public function __construct(
        private JobRepository $jobRepository,
        private EntityManagerInterface $entityManager
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('queue', null, InputOption::VALUE_REQUIRED, 'Filter by queue name');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $queue = $input->getOption('queue');

        $criteria = ['status' => 'failed'];
        if ($queue) {
            $criteria['queue'] = $queue;
        }

        $failedJobs = $this->jobRepository->findBy($criteria);
        $count = count($failedJobs);

        if ($count === 0) {
            $io->info('No failed jobs found.');
            return Command::SUCCESS;
        }

        if (!$io->confirm(sprintf('Are you sure you want to retry %d jobs?', $count), true)) {
            return Command::SUCCESS;
        }

        foreach ($failedJobs as $job) {
            $job->setStatus('waiting');
            $job->setErrorMessage(null);
            $job->setFailedAt(null);
            $job->incrementRetryCount(); // Manual retry might increment, or reset? Spec implies retries are automatic, manual restart is 'intervention'. Let's keep count or reset? Usually reset if "fixing" it. But let's increment for audit.
        }

        $this->entityManager->flush();

        $io->success(sprintf('Retried %d jobs.', $count));

        return Command::SUCCESS;
    }
}
