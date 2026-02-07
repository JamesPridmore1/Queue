<?php

namespace App\Command;

use App\Repository\JobRepository;
use App\Service\JobExecutor;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:worker:run',
    description: 'Run a worker for a specific named queue',
)]
class RunWorkerCommand extends Command
{
    public function __construct(
        private JobRepository $jobRepository,
        private EntityManagerInterface $entityManager,
        private JobExecutor $jobExecutor
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('queue', InputArgument::REQUIRED, 'The queue name to consume from')
            ->addOption('limit', 'l', InputOption::VALUE_REQUIRED, 'Limit number of jobs to process', 0)
            ->addOption('sleep', 's', InputOption::VALUE_REQUIRED, 'Seconds to sleep when idle', 1);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $queue = $input->getArgument('queue');
        $limit = (int) $input->getOption('limit');
        $sleep = (int) $input->getOption('sleep');

        $io->title(sprintf('Starting worker for queue "%s"', $queue));

        $processed = 0;

        while (true) {
            // Find next job
            // We use a transaction with pessimistic write lock to prevent race conditions
            $this->entityManager->beginTransaction();
            
            try {
                // Find one waiting job for this queue
                // Note: In high concurrency, "SELECT ... FOR UPDATE SKIP LOCKED" is best.
                // Doctrine doesn't natively support SKIP LOCKED in findOneBy, requires native query or DQL hint.
                // For MVP/Postgres, we can try to lock it.
                
                $job = $this->jobRepository->findNextJobForQueue($queue);
                
                if (!$job) {
                    $this->entityManager->commit(); // release transaction
                    
                    if ($limit > 0 && $processed >= $limit) {
                        break;
                    }
                    
                    sleep($sleep);
                    continue;
                }

                // Lock it
                $this->entityManager->lock($job, \Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE);
                
                // Double check status after lock
                if ($job->getStatus() !== 'waiting') {
                     $this->entityManager->commit();
                     continue;
                }
                
                // Execute using our service (which handles its own flushes, but we are in a transaction?)
                // JobExecutor flushes. If we are in transaction, flush just sends to DB but doesn't commit.
                // We should probably commit after execution.
                
                $io->text(sprintf('[%s] Processing Job %s', date('H:i:s'), $job->getId()));
                
                $this->jobExecutor->execute($job);
                
                $this->entityManager->commit();
                $processed++;
                $io->success(sprintf('Job %s processed', $job->getId()));

                if ($limit > 0 && $processed >= $limit) {
                    break;
                }

            } catch (\Throwable $e) {
                // Rollback if something crashed hard, though JobExecutor catches most job-level errors.
                if ($this->entityManager->getConnection()->isTransactionActive()) {
                    $this->entityManager->rollback();
                }
                $io->error('Worker error: ' . $e->getMessage());
                sleep(5); // Backoff on infrastructure error
            }
            
            // Clear entity manager to prevent memory leaks in long running processes
            $this->entityManager->clear();
        }

        return Command::SUCCESS;
    }
}
