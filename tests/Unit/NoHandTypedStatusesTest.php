<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Keeps the approval statuses in one place: app/ and resources/views/ must use ApprovalStatus constants
 * instead of typing 'draft', 'submitted', 'returned', 'awaiting_ched' or 'approved' (or a return reason) by hand.
 */
class NoHandTypedStatusesTest extends TestCase
{
    private const ALLOWED = ['app/Services/Curriculum/Approval/ApprovalStatus.php'];

    public function test_statuses_are_not_typed_by_hand(): void
    {
        $root = dirname(__DIR__, 2);
        $found = [];
        foreach (['app', 'resources/views'] as $folder) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$folder));
            foreach ($files as $file) {
                if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.php')) {
                    continue;
                }
                $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
                if (in_array($relative, self::ALLOWED, true)) {
                    continue;
                }
                foreach (file($file->getPathname()) as $number => $line) {
                    if (preg_match('/[\'"](draft|submitted|returned|approved|awaiting_ched|draft_corrections|ched_corrections)[\'"]/', $line)) {
                        $found[] = $relative.':'.($number + 1).'  '.trim($line);
                    }
                }
            }
        }

        $this->assertSame([], $found, "Use ApprovalStatus constants instead of these hand-typed statuses:\n".implode("\n", $found));
    }
}
