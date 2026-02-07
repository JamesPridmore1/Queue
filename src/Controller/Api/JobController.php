<?php

namespace App\Controller\Api;

use App\Entity\Job;
use App\Repository\JobRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use App\Message\ProcessJobMessage;

#[Route('/api/jobs', name: 'api_jobs_')]
class JobController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private JobRepository $jobRepository,
        private SerializerInterface $serializer,
        private ValidatorInterface $validator,
        private MessageBusInterface $bus
    ) {
    }

    #[Route('', name: 'submit', methods: ['POST'])]
    public function submit(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        if (!$data) {
            return $this->json(['error' => 'Invalid JSON'], Response::HTTP_BAD_REQUEST);
        }

        $queue = $data['queue'] ?? 'default';
        $type = $data['type'] ?? 'automatic';
        $payload = $data['payload'] ?? [];
        $priority = $data['priority'] ?? 0;
        $uniqueKey = $data['unique_key'] ?? null;
        $runAt = isset($data['run_at']) ? new \DateTimeImmutable($data['run_at']) : null;

        // Idempotency check
        if ($uniqueKey) {
            $existingJob = $this->jobRepository->findOneBy(['uniqueKey' => $uniqueKey]);
            if ($existingJob && in_array($existingJob->getStatus(), ['waiting', 'in_process'])) {
                return $this->json([
                    'id' => $existingJob->getId(),
                    'status' => 'exists',
                    'message' => 'Job with this unique key is already processing/waiting'
                ], Response::HTTP_OK);
            }
        }

        $job = new Job();
        $job->setQueue($queue);
        $job->setType($type);
        $job->setPayload($payload);
        $job->setPriority((int) $priority);
        $job->setUniqueKey($uniqueKey);
        $job->setRunAt($runAt);
        $job->setStatus('waiting');

        $this->entityManager->persist($job);
        $this->entityManager->flush();

        // Dispatch to real queue
        $this->bus->dispatch(new ProcessJobMessage($job->getId()->toRfc4122()));

        return $this->json([
            'id' => $job->getId(),
            'status' => 'submitted',
            'queue' => $job->getQueue()
        ], Response::HTTP_CREATED);
    }

    #[Route('/{id}', name: 'status', methods: ['GET'])]
    public function status(string $id): JsonResponse
    {
        if (!Uuid::isValid($id)) {
             return $this->json(['error' => 'Invalid UUID'], Response::HTTP_BAD_REQUEST);
        }

        $job = $this->jobRepository->find($id);

        if (!$job) {
            return $this->json(['error' => 'Job not found'], Response::HTTP_NOT_FOUND);
        }

        return $this->json($job, Response::HTTP_OK, [], ['groups' => 'job:read', 'ignored_attributes' => ['logs']]);
    }

    #[Route('/{id}/logs', name: 'logs', methods: ['GET'])]
    public function logs(string $id): JsonResponse
    {
        if (!Uuid::isValid($id)) {
             return $this->json(['error' => 'Invalid UUID'], Response::HTTP_BAD_REQUEST);
        }

        $job = $this->jobRepository->find($id);

        if (!$job) {
            return $this->json(['error' => 'Job not found'], Response::HTTP_NOT_FOUND);
        }

        $logs = $job->getLogs();
        // Manually format logs or use serializer groups
        $logData = [];
        foreach ($logs as $log) {
            $logData[] = [
                'level' => $log->getLevel(),
                'message' => $log->getMessage(),
                'context' => $log->getContext(),
                'created_at' => $log->getCreatedAt()->format(\DateTimeInterface::ATOM),
            ];
        }

        return $this->json($logData);
    }

    #[Route('/{id}/cancel', name: 'cancel', methods: ['POST'])]
    public function cancel(string $id): JsonResponse
    {
        if (!Uuid::isValid($id)) {
             return $this->json(['error' => 'Invalid UUID'], Response::HTTP_BAD_REQUEST);
        }

        $job = $this->jobRepository->find($id);

        if (!$job) {
            return $this->json(['error' => 'Job not found'], Response::HTTP_NOT_FOUND);
        }

        if (in_array($job->getStatus(), ['completed', 'failed', 'cancelled'])) {
            return $this->json(['error' => 'Job cannot be cancelled in current state'], Response::HTTP_BAD_REQUEST);
        }

        $job->setStatus('cancelled');
        $this->entityManager->flush();

        return $this->json(['status' => 'cancelled']);
    }
}
