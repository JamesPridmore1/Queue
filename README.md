# Queue System

A robust, database-backed queue system built with Symfony 6.4 and Doctrine. This application handles job submission, processing, and status tracking with a focus on reliability and scalability.

## Prerequisites

- **Docker** and **Docker Compose**
- **PHP 8.1+** and **Composer** (for local development/interaction)

## Installation

1.  **Clone the repository:**
    ```bash
    git clone <repository-url>
    cd QueueSystem
    ```

2.  **Start the infrastructure:**
    This project uses Docker Compose to spin up a PostgreSQL database.
    ```bash
    docker compose up -d
    ```

3.  **Install PHP dependencies:**
    ```bash
    composer install
    ```

4.  **Set up the database:**
    Run the migrations to create the necessary tables.
    ```bash
    php bin/console doctrine:migrations:migrate
    ```

## Configuration

Configuration is handled via the `.env` file. The default configuration uses the Dockerized PostgreSQL instance.
- **DATABASE_URL**: Connection string for the database.
- **MESSENGER_TRANSPORT_DSN**: Transport for Symfony Messenger (defaults to Doctrine).

## Usage

### 1. Submitting Jobs

You can submit jobs via the CLI or the HTTP API.

**CLI:**
```bash
php bin/console app:job:submit <queue-name> <type> --payload='{"key":"value"}'
```
Example:
```bash
php bin/console app:job:submit default email_sending --payload='{"email":"user@example.com"}'
```

**API:**
Send a `POST` request to `/api/jobs`:
```json
POST /api/jobs
Content-Type: application/json

{
    "queue": "default",
    "type": "email_sending",
    "payload": {
        "email": "user@example.com",
        "subject": "Hello!"
    },
    "priority": 10
}
```

### 2. Checking Job Status

**API:**
Send a `GET` request to `/api/jobs/{uuid}` to retrieve the current status of a job.
```bash
GET /api/jobs/550e8400-e29b-41d4-a716-446655440000
```

### 3. Running Workers

#### Internal Worker
To process jobs using the built-in worker implementation (which currently simulates work):

```bash
php bin/console app:worker:run <queue-name>
```
Options:
- `--limit (-l) <number>`: Stop after processing N jobs.
- `--sleep (-s) <seconds>`: Sleep time when idle.

#### External Worker
(Planned Feature): The system is designed to support external workers via API. Endpoints to `claim` and `complete` jobs will be available at `/api/jobs/claim` and `/api/jobs/{id}/complete`.

## Database Management

### Backup

You can back up the database using the provided PowerShell script (Windows) or manually via Docker.

**Using Script (Windows):**
```powershell
./bin/db-backup.ps1
```
This will create a `backup_YYYYMMDD_HHMMSS.sql` file in your current directory.

**Manual Command:**
```bash
docker compose exec -T database pg_dump -U app app > backup.sql
```

### Restore

**WARNING**: This will overwrite your current database.

```powershell
# Windows (PowerShell)
Get-Content backup.sql | docker compose exec -T database psql -U app app
```

```bash
# Linux / Mac / WSL
cat backup.sql | docker compose exec -T database psql -U app app
```

## Admin Dashboard

An admin interface is available (requires `easycorp/easyadmin-bundle`).
URL: `http://localhost:8000/admin` (if running via `symfony server:start`)

## Running Tests

(Instructions to be added once test suite is configured)
