<?php

namespace App\Tests\Controller;

use App\Application\ProjectBoard;
use App\Application\ProjectFiles;
use App\Entity\Company;
use App\Tests\CleansStorage;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ProjectFileTest extends WebTestCase
{
    use CleansStorage;

    public function testFilesAreListedAndViewable(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $tool = new SchemaTool($em);
        $tool->dropSchema($em->getMetadataFactory()->getAllMetadata());
        $tool->createSchema($em->getMetadataFactory()->getAllMetadata());
        $em->persist((new Company())->setName('Acme'));
        $em->flush();
        $storage = $this->cleanStorage();

        $projectId = json_decode(static::getContainer()->get(ProjectBoard::class)->createProject('Launch'), true)['id'];
        static::getContainer()->get(ProjectFiles::class)->write($projectId, 'guidelines/tone.md', '<script>alert(1)</script> Friendly.');

        $client->request('GET', '/projects/'.$projectId);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table a[href$="/files/guidelines/tone.md"]', 'guidelines/tone.md');

        $client->request('GET', '/projects/'.$projectId.'/files/guidelines/tone.md');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'guidelines/tone.md');
        self::assertSelectorTextContains('.msg-markdown', 'Friendly.');
        self::assertStringNotContainsString('<script>alert', (string) $client->getResponse()->getContent(), 'content is escaped');

        mkdir($storage.'/projects/'.$projectId.'/output', 0777, true);
        file_put_contents($storage.'/projects/'.$projectId.'/output/logo.png', "\x89PNG\0\0");
        $client->request('GET', '/projects/'.$projectId.'/files/output/logo.png');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('p.muted:nth-of-type(2)', 'not a text file');

        $client->request('GET', '/projects/'.$projectId.'/files/missing.md');
        self::assertResponseStatusCodeSame(404);
    }
}
