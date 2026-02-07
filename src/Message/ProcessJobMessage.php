<?php

namespace App\Message;

class ProcessJobMessage
{
    public function __construct(
        private string $jobId
    ) {
    }

    public function getJobId(): string
    {
        return $this->jobId;
    }
}
