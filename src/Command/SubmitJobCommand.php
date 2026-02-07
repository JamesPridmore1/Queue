<?php

namespace App\Command;

use App\Entity\Job;
use App\Message\ProcessJobMessage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:job:submit',
    description: 'Submit a new job to the queue',
)]
class SubmitJobCommand extends Command
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private \Symfony\Component\Messenger\MessageBusInterface $bus
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('queue', InputArgument::OPTIONAL, 'Queue name', 'default')
            ->addOption('payload', 'p', InputOption::VALUE_REQUIRED, 'JSON payload', '{}')
            ->addOption('type', 't', InputOption::VALUE_REQUIRED, 'Job type', 'automatic')
            ->addOption('priority', null, InputOption::VALUE_REQUIRED, 'Priority', 0)
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $queue = $input->getArgument('queue');
        $payloadJson = $input->getOption('payload');
        $type = $input->getOption('type');
        $priority = (int) $input->getOption('priority');

        $payload = json_decode($payloadJson, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $io->error('Invalid JSON payload');
            return Command::FAILURE;
        }

        $job = new Job();
        $job->setQueue($queue);
        $job->setType($type);
        $job->setPayload($payload);
        $job->setPriority($priority);
        $job->setStatus('waiting');

        $this->entityManager->persist($job);
        $this->entityManager->flush();

        $this->bus->dispatch(new ProcessJobMessage($job->getId()->toRfc4122()));

        $io->success(sprintf('Job %s submitted to queue "%s"', $job->getId(), $queue));

        return Command::SUCCESS;
    }
}
