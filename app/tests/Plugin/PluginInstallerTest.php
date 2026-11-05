<?php

namespace App\Tests\Plugin;

use App\Plugin\InvalidPluginException;
use App\Plugin\PluginInstaller;
use App\Plugin\PluginRegistry;
use App\Repository\PluginRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;

final class PluginInstallerTest extends KernelTestCase
{
    private string $work;

    protected function setUp(): void
    {
        self::bootKernel();
        $dir = static::getContainer()->getParameter('app.plugins_dir');
        self::assertSame('plugins_test', basename($dir));
        $fs = new Filesystem();
        $fs->remove($dir);
        $this->work = sys_get_temp_dir().'/orchestra-plugin-test-'.bin2hex(random_bytes(4));
        $fs->mkdir($this->work);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $tool = new SchemaTool($em);
        $metadata = $em->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->work);
        parent::tearDown();
    }

    private function makePlugin(string $name): string
    {
        $dir = $this->work.'/'.$name;
        mkdir($dir.'/skills/hello', 0777, true);
        file_put_contents($dir.'/plugin.yaml', "name: $name\nversion: \"1.0\"\ndescription: Test\n");
        file_put_contents($dir.'/skills/hello/SKILL.md', "---\nname: hello\n---\nHi\n");

        return $dir;
    }

    public function testInstallsFromFolderAndRegistersIt(): void
    {
        $installer = static::getContainer()->get(PluginInstaller::class);
        $plugin = $installer->install($this->makePlugin('demo'));

        self::assertSame('demo', $plugin->getName());
        self::assertFileExists($installer->pathFor('demo').'/skills/hello/SKILL.md');
        $registry = static::getContainer()->get(PluginRegistry::class);
        self::assertSame(['demo'], array_map(fn ($p) => $p->manifest->name, $registry->enabled()));

        $plugin->setEnabled(false);
        static::getContainer()->get(EntityManagerInterface::class)->flush();
        $registry->reset();
        self::assertSame([], $registry->enabled());

        $installer->remove($plugin);
        self::assertDirectoryDoesNotExist($installer->pathFor('demo'));
    }

    public function testInstallsFromZipWithTopLevelFolder(): void
    {
        $src = $this->makePlugin('zipped');
        $zipFile = $this->work.'/zipped.zip';
        $zip = new \ZipArchive();
        $zip->open($zipFile, \ZipArchive::CREATE);
        $zip->addFile($src.'/plugin.yaml', 'zipped/plugin.yaml');
        $zip->addFile($src.'/skills/hello/SKILL.md', 'zipped/skills/hello/SKILL.md');
        $zip->close();

        $plugin = static::getContainer()->get(PluginInstaller::class)->install($zipFile);
        self::assertSame('zipped', $plugin->getName());
    }

    public function testRejectsZipSlip(): void
    {
        $zipFile = $this->work.'/evil.zip';
        $zip = new \ZipArchive();
        $zip->open($zipFile, \ZipArchive::CREATE);
        $zip->addFromString('plugin.yaml', "name: evil\nversion: 1\n");
        $zip->addFromString('../escaped.txt', 'x');
        $zip->close();

        $this->expectException(InvalidPluginException::class);
        static::getContainer()->get(PluginInstaller::class)->install($zipFile);
    }

    public function testRejectsSymlinks(): void
    {
        $dir = $this->makePlugin('linky');
        symlink('/etc/passwd', $dir.'/skills/hello/passwd');

        $this->expectException(InvalidPluginException::class);
        static::getContainer()->get(PluginInstaller::class)->install($dir);
    }

    public function testReinstallUpdatesInPlace(): void
    {
        $installer = static::getContainer()->get(PluginInstaller::class);
        $dir = $this->makePlugin('again');
        $installer->install($dir);
        file_put_contents($dir.'/plugin.yaml', "name: again\nversion: \"2.0\"\n");
        $plugin = $installer->install($dir);

        self::assertSame('2.0', $plugin->getVersion());
        self::assertCount(1, static::getContainer()->get(PluginRepository::class)->findAll());
    }
}
