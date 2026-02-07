<?php

namespace App\Service;

use App\Entity\Job;
use App\Entity\JobLog;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

class JobExecutor
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger
    ) {
    }

    public function execute(Job $job): void
    {
        // Lock / Update Status
        $job->setStatus('in_process');
        $job->setStartedAt(new \DateTimeImmutable());
        $this->entityManager->flush();

        try {
            $this->log($job, 'info', 'Job processing started');

            // Simulate work based on type
            // In a real app, this would delegate to specific strategies based on $job->getType()
            
            // Testing payload for duration override
            $payload = $job->getPayload() ?? [];
            $duration = $payload['duration'] ?? 2;
            
            sleep((int)$duration);

            if (isset($payload['throw_error'])) {
                throw new \RuntimeException('Simulated failure triggered by payload');
            }

            $job->setResult(['status' => 'success', 'processed_at' => date('c')]);
            $job->setStatus('completed');
            $job->setCompletedAt(new \DateTimeImmutable());
            $this->log($job, 'info', 'Job completed successfully');

        } catch (\Throwable $e) {
            $job->setStatus('failed');
            $job->setErrorMessage($e->getMessage());
            $job->setFailedAt(new \DateTimeImmutable());
            $job->incrementRetryCount();
            
            $this->log($job, 'error', 'Job failed: ' . $e->getMessage());
            
            // We don't rethrow here because the custom worker needs to handle the loop.
            // If called from Messenger, the caller can decide to rethrow if they want Messenger retries.
        } finally {
            $this->entityManager->flush();
        }
    }

    private function log(Job $job, string $level, string $message): void
    {
        $log = new JobLog();
        $log->setJob($job);
        $log->setLevel($level);
        $log->setMessage($message);
        
        $this->entityManager->persist($log);
        // flush is called in finally block/sender
    }
}
