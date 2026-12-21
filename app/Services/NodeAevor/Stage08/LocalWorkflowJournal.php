<?php

declare(strict_types=1);

namespace Pterodactyl\Services\NodeAevor\Stage08;

use InvalidArgumentException;
use RuntimeException;

/**
 * Operator-local journal fixture/storage seam for a single host. The root must
 * be provisioned exclusively for the trusted worker (0700), outside webroot.
 * No customer-supplied path. CAS + flock prevents concurrent stale dispatch.
 * A cluster deployment needs a shared transactional store with equivalent CAS.
 * A write error after rename is uncertain: reload and reconcile, never dispatch.
 */
final class LocalWorkflowJournal
{
    private const MAX_BYTES = 262144;

    public function __construct(private readonly string $root)
    {
        if (realpath($root) !== $root || !is_dir($root) || is_link($root) || (fileperms($root) & 0777) !== 0700 || (function_exists('posix_geteuid') && fileowner($root) !== posix_geteuid())) {
            throw new InvalidArgumentException('Journal root must be a dedicated private directory.');
        }
    }

    /** Create the first revision without replacement. */
    public function create(WorkflowRun $run): void
    {
        $record = $run->journal();
        if ($record['events'] !== []) {
            throw new InvalidArgumentException('Initial journal must have no transitions.');
        }
        $this->locked($record['run'], function (string $path) use ($record): void {
            if (file_exists($path) || is_link($path)) {
                throw new RuntimeException('Run already exists.');
            }
            $this->write($path, $record);
        });
    }

    public function load(string $id, WorkflowDefinition $definition): WorkflowRun
    {
        return $this->locked($id, function (string $path) use ($definition, $id): WorkflowRun {
            $record = $this->read($path);
            if (($record['run'] ?? null) !== $id) {
                throw new RuntimeException('Journal identity mismatch.');
            }
            return WorkflowRun::restore($definition, $record);
        });
    }

    /** Append exactly one transition with optimistic revision + prefix check. */
    public function append(WorkflowRun $run, int $expectedRevision): void
    {
        $record = $run->journal();
        if ($expectedRevision < 0 || count($record['events']) !== $expectedRevision + 1) {
            throw new InvalidArgumentException('Exactly one transition is required.');
        }
        $this->locked($record['run'], function (string $path) use ($record, $expectedRevision): void {
            $current = $this->read($path);
            if (($current['run'] ?? null) !== $record['run'] || ($current['created'] ?? null) !== $record['created'] || ($current['digest'] ?? null) !== $record['digest'] || ($current['version'] ?? null) !== $record['version'] || ($current['events'] ?? null) !== array_slice($record['events'], 0, $expectedRevision)) {
                throw new RuntimeException('Stale or divergent workflow journal.');
            }
            $this->write($path, $record);
        });
    }

    private function locked(string $id, callable $fn): mixed
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/D', $id)) {
            throw new InvalidArgumentException('Invalid journal identity.');
        }
        $path = $this->root . '/' . $id;
        $lockPath = $path . '.lock';
        if (is_link($lockPath)) {
            throw new RuntimeException('Unsafe journal lock.');
        }
        // Exclusive initial creation, then reopen existing regular lock file.
        $lock = @fopen($lockPath, 'x+b');
        if ($lock !== false) {
            if (!chmod($lockPath, 0600)) {
                fclose($lock);
                throw new RuntimeException('Cannot protect journal lock.');
            }
        } else {
            $lock = @fopen($lockPath, 'r+b');
        }
        if ($lock === false) {
            throw new RuntimeException('Cannot open journal lock.');
        }
        try {
            $info = fstat($lock);
            if ($info === false || ($info['mode'] & 0170000) !== 0100000 || ($info['mode'] & 0777) !== 0600 || !flock($lock, LOCK_EX)) {
                throw new RuntimeException('Cannot acquire journal lock.');
            }
            return $fn($path . '.json');
        } finally {
            fclose($lock);
        }
    }

    private function read(string $path): array
    {
        if (is_link($path) || !is_file($path) || (fileperms($path) & 0777) !== 0600) {
            throw new RuntimeException('Journal unavailable or unsafe.');
        }
        $raw = file_get_contents($path, false, null, 0, self::MAX_BYTES + 1);
        if ($raw === false || strlen($raw) > self::MAX_BYTES) {
            throw new RuntimeException('Journal exceeds read limit.');
        }
        $value = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($value)) {
            throw new RuntimeException('Invalid journal record.');
        }
        return $value;
    }

    private function write(string $path, array $value): void
    {
        $raw = json_encode($value, JSON_THROW_ON_ERROR);
        if (strlen($raw) > self::MAX_BYTES) {
            throw new RuntimeException('Journal exceeds write limit.');
        }
        $tmp = $this->root . '/.pending-' . bin2hex(random_bytes(16));
        $handle = @fopen($tmp, 'xb');
        if ($handle === false) {
            throw new RuntimeException('Cannot create journal staging.');
        }
        try {
            if (!chmod($tmp, 0600) || fwrite($handle, $raw) !== strlen($raw) || !fflush($handle) || !fsync($handle)) {
                throw new RuntimeException('Cannot persist journal staging.');
            }
            fclose($handle);
            $handle = null;
            if (!rename($tmp, $path)) {
                throw new RuntimeException('Cannot publish journal revision.');
            }
            // Linux local storage: fsync directory metadata after atomic rename.
            $dir = @fopen($this->root, 'r');
            if ($dir === false) {
                throw new RuntimeException('Journal publication requires reconciliation.');
            }
            try {
                if (!fsync($dir)) {
                    throw new RuntimeException('Journal publication requires reconciliation.');
                }
            } finally {
                fclose($dir);
            }
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
            if (is_file($tmp)) {
                unlink($tmp);
            }
        }
    }
}
