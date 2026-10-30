<?php

namespace App\Tests;

use Symfony\Component\Filesystem\Filesystem;

/** Starts a test with an empty project file storage. Only ever removes the dedicated test directory. */
trait CleansStorage
{
    private function cleanStorage(): string
    {
        $dir = static::getContainer()->getParameter('app.storage_dir');
        if ('storage_test' !== basename($dir)) {
            throw new \LogicException(sprintf('Refusing to clean "%s": not the test storage directory.', $dir));
        }
        (new Filesystem())->remove($dir);

        return $dir;
    }
}
