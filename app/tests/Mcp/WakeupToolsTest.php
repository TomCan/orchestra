<?php

namespace App\Tests\Mcp;

use App\Ai\Tool\ToolErrors as NativeToolErrors;
use App\Ai\Tool\WakeupTools as NativeWakeupTools;
use App\Entity\Agent;
use App\Entity\Company;
use App\Entity\Conversation;
use App\Security\CurrentAgent;
use App\Security\RunTokenManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Drives the wake-up tools through the real MCP endpoint, as an external harness would, with a run token
 * that carries the conversation, and through the native tool class.
 */
final class WakeupToolsTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Agent $agent;
    private Conversation $conversation;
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
        $this->agent = (new Agent($company))->setName('Writer')->setTitle('Copywriter')
            ->setResponsibilities('Writes')->setAdapter('claude_code')->setAdapterConfig(['model' => 'sonnet']);
        $this->conversation = new Conversation($this->agent, 'Chat');
        $this->em->persist($company);
        $this->em->persist($this->agent);
        $this->em->persist($this->conversation);
        $this->em->flush();

        $this->connect(static::getContainer()->get(RunTokenManager::class)->issue($this->agent->getId(), 3600, $this->conversation->getId()));
    }

    public function testScheduleListAndCancelThroughMcp(): void
    {
        $at = (new \DateTimeImmutable('+1 day', new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');

        $scheduled = $this->callTool('schedule_wakeup', ['at' => $at, 'message' => 'Check the build']);
        self::assertSame($this->conversation->getId(), $scheduled['conversationId'], 'the run token tells which conversation the call belongs to');
        self::assertSame($at, $scheduled['runAt']);

        $listed = $this->callTool('list_wakeups', []);
        self::assertSame([$scheduled['id']], array_column($listed, 'id'));

        self::assertSame('cancelled', $this->callTool('cancel_wakeup', ['id' => $scheduled['id']])['status']);
        self::assertSame([], $this->callTool('list_wakeups', []));
    }

    public function testBadTimeComesBackAsToolError(): void
    {
        $result = $this->call('schedule_wakeup', ['at' => 'tomorrow at 9', 'message' => 'x']);

        self::assertTrue($result['isError']);
        self::assertStringContainsString('explicit offset', $result['content'][0]['text']);
    }

    public function testTokenWithoutConversationCanOnlyTargetNew(): void
    {
        $this->connect(static::getContainer()->get(RunTokenManager::class)->issue($this->agent->getId()));
        $at = (new \DateTimeImmutable('+1 day', new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');

        $refused = $this->call('schedule_wakeup', ['at' => $at, 'message' => 'x']);
        self::assertTrue($refused['isError']);
        self::assertStringContainsString('target "new"', $refused['content'][0]['text']);

        $fresh = $this->callTool('schedule_wakeup', ['at' => $at, 'message' => 'x', 'target' => 'new']);
        self::assertNull($fresh['conversationId']);
    }

    public function testNativeToolsUseTheDeclaredConversationAndReportErrorsToTheModel(): void
    {
        $tools = static::getContainer()->get(NativeWakeupTools::class);
        $current = static::getContainer()->get(CurrentAgent::class);
        $at = (new \DateTimeImmutable('+1 day', new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');
        // The MCP requests of setUp left the fixtures detached; a native run always gets a freshly loaded agent.
        $agent = $this->em->find(Agent::class, $this->agent->getId());

        $scheduled = $current->runAs($agent, fn () => json_decode($tools->scheduleWakeup($at, 'Native'), true), $this->conversation->getId());
        self::assertSame($this->conversation->getId(), $scheduled['conversationId']);

        try {
            $current->runAs($agent, fn () => $tools->scheduleWakeup('soon', 'x'), $this->conversation->getId());
            self::fail('Expected a tool error.');
        } catch (NativeToolErrors $e) {
            self::assertStringContainsString('explicit offset', $e->getToolCallResult());
        }
    }

    private function connect(string $token): void
    {
        $this->headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json, text/event-stream', 'HTTP_AUTHORIZATION' => 'Bearer '.$token];
        $response = $this->rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-03-26', 'capabilities' => new \stdClass(), 'clientInfo' => ['name' => 'test', 'version' => '1']]]);
        $this->headers['HTTP_MCP_SESSION_ID'] = (string) $response->headers->get('Mcp-Session-Id');
        $this->rpc(['jsonrpc' => '2.0', 'method' => 'notifications/initialized']);
    }

    /** @return array<mixed> the raw tool result, errors included */
    private function call(string $name, array $arguments): array
    {
        $response = $this->rpc(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => (object) $arguments]]);

        return json_decode($response->getContent(), true)['result'] ?? self::fail($response->getContent());
    }

    /** @return array<mixed> */
    private function callTool(string $name, array $arguments): array
    {
        $result = $this->call($name, $arguments);
        self::assertFalse($result['isError'] ?? false, $result['content'][0]['text'] ?? '');

        return json_decode($result['content'][0]['text'], true);
    }

    private function rpc(array $body): \Symfony\Component\HttpFoundation\Response
    {
        $this->client->request('POST', '/mcp', [], [], $this->headers, json_encode($body));

        return $this->client->getResponse();
    }
}
