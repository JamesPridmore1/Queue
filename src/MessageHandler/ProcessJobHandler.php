<?php

namespace App\MessageHandler;

use App\Entity\Job;
use App\Entity\JobLog;
use App\Message\ProcessJobMessage;
use App\Repository\JobRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Psr\Log\LoggerInterface;

#[AsMessageHandler]
class ProcessJobHandler
{
    public function __construct(
        private JobRepository $jobRepository,
        private \App\Service\JobExecutor $jobExecutor,
        private LoggerInterface $logger
    ) {
    }

    public function __invoke(ProcessJobMessage $message)
    {
        $job = $this->jobRepository->find($message->getJobId());

        if (!$job) {
            $this->logger->error('Job not found for processing', ['id' => $message->getJobId()]);
            return;
        }

        if ($job->getStatus() === 'cancelled') {
             $this->logger->info('Job cancelled, skipping', ['id' => $message->getJobId()]);
             return;
        }

        // Delegate to Executor
        $this->jobExecutor->execute($job);
    }


}
