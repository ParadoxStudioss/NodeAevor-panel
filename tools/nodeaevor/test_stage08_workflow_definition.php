<?php

declare(strict_types=1);

require __DIR__ . '/../../app/Services/NodeAevor/Stage08/WorkflowDefinition.php';

use Pterodactyl\Services\NodeAevor\Stage08\WorkflowDefinition as Workflow;

$checks = 0;
function check(bool $ok, string $label): void
{
    global $checks;
    if (!$ok) {
        throw new RuntimeException('Failed: ' . $label);
    }
    ++$checks;
}
function refused(array|string $input, string $label, string $expected = ''): void
{
    try {
        is_array($input) ? Workflow::fromArray($input) : Workflow::fromJson($input);
    } catch (InvalidArgumentException $exception) {
        check($expected === '' || str_contains($exception->getMessage(), $expected), $label . ' reason');
        return;
    }
    check(false, $label . ' accepted');
}
function node(string $id, string $kind, array $config, array $options = []): array
{
    return ['id' => $id, 'kind' => $kind, 'config' => $config] + $options;
}
function edge(string $from, string $to, string $on = 'success'): array
{
    return ['from' => $from, 'to' => $to, 'on' => $on];
}
function graph(array $nodes, array $edges = []): array
{
    return ['version' => 1, 'nodes' => $nodes, 'edges' => $edges];
}
$server = '0f926cb2-cf32-4e31-bb7a-501a9d172923';
$warn = node('warn', 'command', ['server' => $server, 'command' => 'say secret-fixture-string']);
$stop = node('stop', 'power', ['server' => $server, 'signal' => 'stop']);
$backup = node('backup', 'backup', ['server' => $server, 'label' => 'private-fixture-label'], ['max_attempts' => 2]);
$start = node('start', 'power', ['server' => $server, 'signal' => 'start']);
$notify = node('notify', 'notification', ['destination' => 'private-destination', 'template' => 'private-template']);
$condition = node('condition', 'condition', ['server' => $server, 'field' => 'server_state', 'operator' => 'eq', 'value' => 'running']);
$http = node('callback', 'http', ['endpoint' => 'private-endpoint', 'template' => 'private-template']);
$delay = node('delay', 'delay', ['seconds' => 30]);
$maintenance = node('maintenance', 'maintenance', ['server' => $server, 'policy' => 'approved-policy']);
$update = node('update', 'update_request', ['server' => $server, 'policy' => 'approved-update']);
$g = graph([$start, $backup, $stop, $warn, $notify], [edge('backup', 'notify', 'failure'), edge('warn', 'stop'), edge('stop', 'backup'), edge('backup', 'start')]);
$plan = Workflow::fromArray($g)->dryRun();
check($plan['entry'] === 'warn', 'entry');
check($plan['levels'] === [['warn'], ['stop'], ['backup'], ['notify', 'start']], 'deterministic levels');
check($plan['execution_authorized'] === false && $plan['effects_performed'] === 0, 'non-executing');
check($plan['mode'] === 'structural_preview_only', 'honest mode');
$steps = array_column($plan['steps'], null, 'id');
check($steps['warn']['required_stock_permission'] === 'control.console', 'console permission');
check($steps['stop']['required_stock_permission'] === 'control.stop', 'stop permission');
check($steps['start']['required_stock_permission'] === 'control.start', 'start permission');
check($steps['backup']['required_stock_permission'] === 'backup.create', 'backup permission');
check($steps['backup']['requires_idempotency_review'] === true, 'retry review');
check($steps['notify']['required_stock_permission'] === null && $steps['notify']['requires_registered_policy'], 'new capability not mapped to stock');
$encoded = json_encode($plan, JSON_THROW_ON_ERROR);
foreach (['secret-fixture-string', 'private-fixture-label', 'private-destination', 'private-template', $server] as $private) {
    check(!str_contains($encoded, $private), 'redaction');
}
$g['nodes'] = array_reverse($g['nodes']);
$g['edges'] = array_reverse($g['edges']);
check(Workflow::fromJson(json_encode($g, JSON_THROW_ON_ERROR))->dryRun() === $plan, 'input order independent');
$g2 = graph([$condition, $start, $notify, $delay], [edge('condition', 'start', 'true'), edge('condition', 'notify', 'false'), edge('start', 'delay'), edge('notify', 'delay')]);
$g2['nodes'][3]['join'] = 'any';
$p2 = Workflow::fromArray($g2)->dryRun();
check($p2['levels'] === [['condition'], ['notify', 'start'], ['delay']], 'conditional join levels');
check(array_column($p2['steps'], null, 'id')['delay']['join'] === 'any', 'join policy');
check(array_column($p2['steps'], null, 'id')['delay']['requires_runtime_authorization'] === false, 'delay has no effect');
foreach ([$http, $maintenance, $update] as $n) {
    $p = Workflow::fromArray(graph([$n]))->dryRun();
    check($p['steps'][0]['requires_registered_policy'] && $p['steps'][0]['required_stock_permission'] === null, 'registered policy');
    check(!str_contains(json_encode($p, JSON_THROW_ON_ERROR), 'private-endpoint'), 'endpoint redaction');
}
refused('{', 'bad JSON');
refused('null', 'null JSON');
refused(str_repeat(' ', Workflow::MAX_BYTES + 1), 'byte limit');
refused(['version' => 2, 'nodes' => [$warn], 'edges' => []], 'unknown version');
refused(graph([]), 'empty nodes');
refused(graph(['bad' => $warn]), 'nonlist nodes');
refused(graph([$warn], ['bad' => edge('warn', 'start')]), 'nonlist edges');
refused(graph([$warn, $warn]), 'duplicate id');
refused(graph([$warn, $start]), 'disconnected roots');
refused(graph([$warn, $start], [edge('warn', 'start'), edge('start', 'warn')]), 'cycle');
refused(graph([$warn, $stop, $start], [edge('stop', 'start'), edge('start', 'stop')]), 'disconnected cycle');
refused(graph([$warn], [edge('warn', 'warn')]), 'self edge');
refused(graph([$warn], [edge('warn', 'unknown')]), 'unknown target');
refused(graph([$warn, $start], [edge('warn', 'start'), edge('warn', 'start', 'failure')]), 'duplicate edge');
refused(graph([$warn, $start], [edge('warn', 'start', 'true')]), 'invalid outcome');
refused(graph([$condition, $start], [edge('condition', 'start', 'true')]), 'missing false branch');
refused(graph([$condition, $start], [edge('condition', 'start')]), 'invalid condition outcome');
refused(graph([node('bad/id', 'delay', ['seconds' => 1])]), 'identifier traversal');
refused(graph([node('123', 'delay', ['seconds' => 1])]), 'numeric identifier');
refused(graph([node('x', 'shell', ['command' => 'echo x'])]), 'arbitrary code kind');
refused(graph([node('x', 'http', ['endpoint' => 'http://127.0.0.1', 'template' => 'a'])]), 'literal loopback URL');
refused(graph([node('x', 'http', ['endpoint' => 'a', 'template' => 'a', 'url' => 'https://example.com'])]), 'unregistered URL field');
refused(graph([node('x', 'http', ['endpoint' => 'a', 'template' => 'a', 'headers' => ['Authorization' => 'secret']])]), 'inline auth header');
refused(graph([node('x', 'command', ['server' => 'other', 'command' => 'x'])]), 'invalid server');
refused(graph([node('x', 'command', ['server' => $server, 'command' => "a\nb"])]), 'multiline command');
refused(graph([node('x', 'command', ['server' => $server, 'command' => str_repeat('a', 513)])]), 'oversize command');
refused(graph([node('x', 'command', ['server' => $server, 'command' => "bad\0text"])]), 'NUL command');
refused(graph([node('x', 'command', ['server' => $server, 'command' => "bad\xff"])]), 'invalid UTF8');
refused(graph([node('x', 'power', ['server' => $server, 'signal' => 'kill'])]), 'unsupported signal');
refused(graph([node('x', 'delay', ['seconds' => '30'])]), 'numeric string');
refused(graph([node('x', 'delay', ['seconds' => 0])]), 'zero delay');
refused(graph([node('x', 'delay', ['seconds' => 3601])]), 'delay bounds');
refused(graph([node('x', 'delay', ['seconds' => 1], ['max_attempts' => 2])]), 'control retry');
refused(graph([node('x', 'backup', ['server' => $server], ['timeout_seconds' => 901])]), 'timeout bounds');
refused(graph([node('x', 'backup', ['server' => $server], ['max_attempts' => 4])]), 'attempt bounds');
refused(graph([node('x', 'backup', ['server' => $server], ['join' => 'random'])]), 'unsupported join');
refused(graph([node('x', 'backup', ['server' => $server], ['timeout_seconds' => null])]), 'null default');
refused(graph([node('x', 'backup', ['server' => $server], ['permissions' => ['*']])]), 'forged permission');
refused(graph([node('x', 'condition', ['server' => $server, 'field' => 'expression', 'operator' => 'eq', 'value' => 'running'])]), 'arbitrary predicate');
$tooMany = [];
for ($i = 0; $i <= Workflow::MAX_NODES; ++$i) {
    $tooMany[] = node('n' . $i, 'delay', ['seconds' => 1]);
}
refused(graph($tooMany), 'node limit');
refused(graph([$warn, $start], array_fill(0, Workflow::MAX_EDGES + 1, edge('warn', 'start'))), 'edge limit');
$nodes = [$warn]; $edges = [];
for ($i = 0; $i <= Workflow::MAX_FANOUT; ++$i) {
    $nodes[] = node('n' . $i, 'delay', ['seconds' => 1]);
    $edges[] = edge('warn', 'n' . $i);
}
refused(graph($nodes, $edges), 'fanout limit');
$nodes = []; $edges = [];
for ($i = 0; $i < 25; ++$i) {
    $nodes[] = node('n' . $i, 'delay', ['seconds' => 3600]);
    if ($i > 0) { $edges[] = edge('n' . ($i - 1), 'n' . $i); }
}
refused(graph($nodes, $edges), 'aggregate delay limit');
check(Workflow::fromArray(graph(array_slice($nodes, 0, 24), array_slice($edges, 0, 23)))->dryRun()['entry'] === 'n0', 'maximum total delay allowed');
// Branching DAG property: every edge must go from a strictly earlier level.
$levelOf = [];
foreach ($p2['levels'] as $level => $ids) {
    foreach ($ids as $id) { $levelOf[$id] = $level; }
}
foreach ($p2['edges'] as $e) {
    check($levelOf[$e['from']] < $levelOf[$e['to']], 'topological ordering');
}
// Error messages are static, not attacker-controlled payloads.
try {
    Workflow::fromArray(graph([node('x', 'http', ['endpoint' => 'SECRET://example', 'template' => 'a'])]));
    check(false, 'secret rejected');
} catch (InvalidArgumentException $e) {
    check(!str_contains($e->getMessage(), 'SECRET'), 'error redacted');
}
$canonical = Workflow::fromArray($g)->exportPrivate();
check(Workflow::fromArray($canonical)->exportPrivate() === $canonical, 'canonical round trip');
check(Workflow::fromArray($canonical)->dryRun() === $plan, 'round trip preserves preview');
$unlabelled = Workflow::fromArray(graph([node('x', 'backup', ['server' => $server])]))->exportPrivate();
check(Workflow::fromArray($unlabelled)->exportPrivate() === $unlabelled, 'unlabelled backup round trip');
check(Workflow::fromJson(json_encode($canonical, JSON_THROW_ON_ERROR))->exportPrivate() === $canonical, 'JSON canonical round trip');
echo "Stage 08 workflow definition: $checks checks passed.\n";
