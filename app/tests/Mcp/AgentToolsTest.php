<?php

namespace App\Tests\Mcp;

use App\Entity\Agent;
use App\Entity\Company;
use App\Security\RunTokenManager;
use App\Tests\CleansStorage;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Drives the agent tools through the real MCP endpoint, as an external harness would.
 */
final class AgentToolsTest extends WebTestCase
{
    use CleansStorage;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Agent $boss;
    private array $headers;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $tool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);

        $company = (new Company())->setName('Acme');
        $this->boss = (new Agent($company))->setName('Boss')->setTitle('Release owner')
            ->setResponsibilities('Runs releases')->setAdapter('claude_code')->setAdapterConfig(['model' => 'sonnet']);
        $this->em->persist($company);
        $this->em->persist($this->boss);
        $this->em->flush();
        $this->cleanStorage();

        $token = static::getContainer()->get(RunTokenManager::class)->issue($this->boss->getId());
        $this->headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json, text/event-stream', 'HTTP_AUTHORIZATION' => 'Bearer '.$token];

        $response = $this->rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-03-26', 'capabilities' => new \stdClass(), 'clientInfo' => ['name' => 'test', 'version' => '1']]]);
        $this->headers['HTTP_MCP_SESSION_ID'] = (string) $response->headers->get('Mcp-Session-Id');
        $this->rpc(['jsonrpc' => '2.0', 'method' => 'notifications/initialized']);
    }

    public function testHireUpdateAndTerminateThroughMcp(): void
    {
        $hired = $this->callTool('hire_agent', ['name' => 'Dev', 'title' => 'Developer', 'responsibilities' => 'Writes code', 'adapterConfig' => '{"model": "opus"}']);
        self::assertSame('opus', $hired['adapterConfig']['model']);
        self::assertSame($this->boss->getId(), $hired['reportsToId'], 'the caller is identified by the run token');

        $updated = $this->callTool('update_agent', ['id' => $hired['id'], 'title' => 'Senior developer']);
        self::assertSame('Senior developer', $updated['title']);

        $terminated = $this->callTool('terminate_agent', ['id' => $hired['id']]);
        self::assertSame('terminated', $terminated['status']);

        self::assertSame(['Boss'], array_column($this->callTool('list_agents', []), 'name'));
    }

    public function testFilesRoundTripThroughMcp(): void
    {
        $project = $this->callTool('create_project', ['name' => 'Launch']);

        $saved = $this->callText('write_project_file', ['projectId' => $project['id'], 'path' => 'guidelines/tone.md', 'content' => "Be friendly.\n"]);
        self::assertSame('Created guidelines/tone.md (13 bytes).', $saved);

        self::assertSame("Be friendly.\n", $this->callText('read_project_file', ['projectId' => $project['id'], 'path' => 'guidelines/tone.md']));
        $listed = $this->callTool('list_project_files', ['projectId' => $project['id'], 'folder' => 'guidelines']);
        self::assertSame(['guidelines/tone.md'], array_column($listed, 'path'));

        $rejected = $this->rpc(['jsonrpc' => '2.0', 'id' => 5, 'method' => 'tools/call', 'params' => ['name' => 'write_project_file', 'arguments' => ['projectId' => $project['id'], 'path' => '../x', 'content' => 'x']]]);
        $result = json_decode($rejected->getContent(), true)['result'];
        self::assertTrue($result['isError']);
        self::assertStringContainsString('not a valid path', $result['content'][0]['text']);

        self::assertStringContainsString('Deleted', $this->callText('delete_project_file', ['projectId' => $project['id'], 'path' => 'guidelines/tone.md']));
    }

    public function testRejectedInputComesBackAsToolError(): void
    {
        $body = $this->rpc(['jsonrpc' => '2.0', 'id' => 9, 'method' => 'tools/call', 'params' => ['name' => 'hire_agent', 'arguments' => ['name' => 'Dev', 'title' => 'Developer', 'responsibilities' => 'Codes', 'adapterConfig' => '["model"]']]]);
        $result = json_decode($body->getContent(), true)['result'];

        self::assertTrue($result['isError']);
        self::assertStringContainsString('JSON object', $result['content'][0]['text']);
    }

    private function callText(string $name, array $arguments): string
    {
        $response = $this->rpc(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => (object) $arguments]]);
        $result = json_decode($response->getContent(), true)['result'] ?? self::fail($response->getContent());
        self::assertFalse($result['isError'] ?? false, $result['content'][0]['text'] ?? '');

        return $result['content'][0]['text'];
    }

    /** @return array<mixed> */
    private function callTool(string $name, array $arguments): array
    {
        $response = $this->rpc(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => (object) $arguments]]);
        $result = json_decode($response->getContent(), true)['result'] ?? self::fail($response->getContent());
        self::assertFalse($result['isError'] ?? false, $result['content'][0]['text'] ?? '');

        return json_decode($result['content'][0]['text'], true);
    }

    private function rpc(array $body): \Symfony\Component\HttpFoundation\Response
    {
        $this->client->request('POST', '/mcp', [], [], $this->headers, json_encode($body));

        return $this->client->getResponse();
    }
}
