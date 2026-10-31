<?php

namespace App\Tests\Application;

use App\Application\ProjectBoard;
use App\Application\ProjectFiles;
use App\Application\TaskArtifacts;
use App\Entity\Company;
use App\Tests\CleansStorage;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class TaskArtifactsTest extends KernelTestCase
{
    use CleansStorage;

    private TaskArtifacts $artifacts;
    private ProjectBoard $board;
    private int $projectId;
    private string $storageDir;

    protected function setUp(): void
    {
        self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $tool = new SchemaTool($em);
        $metadata = $em->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
        $em->persist((new Company())->setName('Acme'));
        $em->flush();
        $this->storageDir = $this->cleanStorage();

        $this->artifacts = static::getContainer()->get(TaskArtifacts::class);
        $this->board = static::getContainer()->get(ProjectBoard::class);
        $this->projectId = json_decode($this->board->createProject('Launch'), true)['id'];
    }

    private function task(string $title): int
    {
        return json_decode($this->board->createTask($this->projectId, $title), true)['id'];
    }

    public function testArtifactsBelongToTheirTaskAndStayOutOfProjectFiles(): void
    {
        $research = $this->task('Research');
        $other = $this->task('Other');

        self::assertStringContainsString('Created', $this->artifacts->write($research, 'findings/report.md', '# Findings'));
        self::assertSame('# Findings', $this->artifacts->read($research, 'findings/report.md'));
        self::assertSame(['findings/report.md'], array_column(json_decode($this->artifacts->list($research), true), 'path'));
        self::assertSame([], json_decode($this->artifacts->list($other), true));
        self::assertSame([], json_decode(static::getContainer()->get(ProjectFiles::class)->list($this->projectId), true));
        self::assertSame(['findings/report.md'], json_decode($this->board->getTask($research), true)['artifacts']);
        self::assertFileExists($this->storageDir.'/projects/'.$this->projectId.'/.artifacts/'.$research.'/findings/report.md');

        $this->artifacts->delete($research, 'findings/report.md');
        self::assertSame([], json_decode($this->artifacts->list($research), true));
    }

    public function testUnknownTasksAndEscapingPathsAreRejected(): void
    {
        $id = $this->task('Research');
        try {
            $this->artifacts->write($id, '../../x.md', 'no');
            self::fail('Path traversal must be rejected.');
        } catch (\InvalidArgumentException) {
        }
        $this->expectExceptionMessage('There is no task 999');
        $this->artifacts->list(999);
    }
}
