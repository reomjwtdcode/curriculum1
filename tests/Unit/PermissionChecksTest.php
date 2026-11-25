<?php

namespace Tests\Unit;

use App\Services\Curriculum\Access\Roles;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * One permission style everywhere: can()/canAny() in PHP, @can in Blade, can: on routes.
 * They answer "no" for a permission that is not in the database yet, so a typo in a name would also just say no.
 * This test catches typos instead: every curricula.* permission name used must be defined in Roles.
 */
class PermissionChecksTest extends TestCase
{
    /** @return array<string, string> relative path => contents */
    private function sources(): array
    {
        $root = dirname(__DIR__, 2);
        $sources = ['routes/web.php' => file_get_contents($root.'/routes/web.php')];
        foreach (['app', 'resources/views'] as $folder) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$folder));
            foreach ($files as $file) {
                if ($file->isFile() && str_ends_with($file->getFilename(), '.php')) {
                    $sources[str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1))] = file_get_contents($file->getPathname());
                }
            }
        }

        return $sources;
    }

    public function test_permissions_are_checked_with_can_not_has_permission_to(): void
    {
        $found = [];
        foreach ($this->sources() as $path => $code) {
            foreach (explode("\n", $code) as $number => $line) {
                if (preg_match('/->(hasPermissionTo|checkPermissionTo|hasAnyPermission)\(/', $line)) {
                    $found[] = $path.':'.($number + 1).'  '.trim($line);
                }
            }
        }

        $this->assertSame([], $found, "Use ->can() / ->canAny() instead:\n".implode("\n", $found));
    }

    public function test_every_permission_name_used_is_defined_in_roles(): void
    {
        $known = Roles::allPermissions();
        $unknown = [];
        foreach ($this->sources() as $path => $code) {
            $names = [];
            // Route guards: can:curricula.x
            preg_match_all('/can:(curricula\.[a-z-]+)/', $code, $route);
            // PHP and Blade checks: can('curricula.x'), canAny([...]), @can('curricula.x'), givePermissionTo(...),
            // and AccessScope's remembered-answer helper $can('curricula.x').
            preg_match_all('/(?:->can|->canAny|@can|givePermissionTo|\$can)\s*\(([^)]*)\)/', $code, $calls);
            foreach ($calls[1] as $arguments) {
                preg_match_all("/'(curricula\.[a-z-]+)'/", $arguments, $quoted);
                $names = [...$names, ...$quoted[1]];
            }
            foreach (array_unique([...$route[1], ...$names]) as $name) {
                if (! in_array($name, $known, true)) {
                    $unknown[] = $path.': '.$name;
                }
            }
        }

        $this->assertSame([], $unknown, "These permission names are not defined in Roles:\n".implode("\n", $unknown));
    }

    public function test_all_permissions_lists_role_permissions_and_extras_once(): void
    {
        $all = Roles::allPermissions();
        $this->assertSame(array_values(array_unique($all)), $all);
        $this->assertContains('curricula.approve', $all);
        $this->assertContains('curricula.manage-oad-details', $all);
        $this->assertContains('curricula.download', $all);
        $this->assertContains('curricula.view-approved', $all);
        $this->assertContains('curricula.revise-approved', $all);
    }
}
