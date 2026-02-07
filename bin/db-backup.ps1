$timestamp = Get-Date -Format "yyyyMMdd_HHmmss"
$filename = "backup_$timestamp.sql"

Write-Host "Backing up database 'app' to $filename..."

# Use double quotes for PowerShell string interpolation if needed, but here simple redirection works via cmd /c or specific PS syntax
# In PowerShell, redirection of binary output from docker might be tricky with encoding.
# Using cmd /c is often safer for raw redirection without encoding issues in PS.

cmd /c "docker compose exec -T database pg_dump -U app app > $filename"

if ($LASTEXITCODE -eq 0) {
    Write-Host "Backup successful: $filename"
} else {
    Write-Host "Backup failed!"
    exit 1
}
