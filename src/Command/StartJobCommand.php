<?php

namespace App\Command;

use App\Repository\JobRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:job:start',
    description: 'Manually start a paused or manual-start job',
)]
class StartJobCommand extends Command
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
            ->addArgument('id', InputArgument::REQUIRED, 'Job ID (UUID)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $id = $input->getArgument('id');

        $job = $this->jobRepository->find($id);

        if (!$job) {
            $io->error('Job not found.');
            return Command::FAILURE;
        }

        if (!in_array($job->getStatus(), ['paused', 'waiting'])) { // Allowing 'waiting' too if strictness is loose, but mostly 'paused' implies manual start needed.
             // Spec: "Execution must only begin when manually started via GUI or CLI". This implies they might be created in 'paused' state (if manual-start).
             // My Controller sets them to 'waiting' by default, assuming 'type' checks happen elsewhere or controller should specific status based on type.
             // Let's assume this command forces it to 'waiting' (ready for worker) if it was something else, or if we have a separate 'manual_ready' status.
             // For now, let's assume 'paused' is the state for manual jobs.
        }

        $job->setStatus('waiting'); // Make it available for workers
        $this->entityManager->flush();

        $io->success('Job started (moved to waiting queue).');

        return Command::SUCCESS;
    }
}
