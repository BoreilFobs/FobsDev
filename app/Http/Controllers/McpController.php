<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\McpTools;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * "Accès IA": a Model Context Protocol endpoint (JSON-RPC over HTTP) so an assistant such as Claude
 * can do in the admin whatever the owner does by hand (the tools are in App\Services\McpTools).
 * The secret key is in the URL, so it works in every client; only its hash is stored.
 */
class McpController extends Controller
{
    private const VERSIONS = ['2025-06-18', '2025-03-26', '2024-11-05'];

    public function __construct(private McpTools $tools) {}

    /* ---------- Settings page: create, replace or revoke the key ---------- */

    public function settings()
    {
        return view('dashboard.ai', [
            'active' => (bool) Setting::get('mcp_key_hash'),
            'lastUsed' => Setting::get('mcp_last_used'),
        ]);
    }

    public function generate()
    {
        $key = Str::random(48);
        Setting::put('mcp_key_hash', hash('sha256', $key));
        Setting::put('mcp_last_used', null);

        return back()->with('mcp_url', route('mcp', $key))->with('success', 'Nouvelle adresse créée. L’ancienne ne fonctionne plus.');
    }

    public function revoke()
    {
        Setting::put('mcp_key_hash', null);

        return back()->with('success', 'Accès IA coupé.');
    }

    /* ---------- The endpoint ---------- */

    public function handle(Request $request, string $key)
    {
        $hash = Setting::get('mcp_key_hash');
        abort_unless($hash && hash_equals($hash, hash('sha256', $key)), 404);

        // the server only answers requests; it opens no event stream and keeps no session
        if (! $request->isMethod('post')) {
            return response('', 405, ['Allow' => 'POST']);
        }

        $payload = json_decode($request->getContent(), true);
        if (! is_array($payload)) {
            return response()->json($this->error(null, -32700, 'Parse error'), 400);
        }

        Setting::put('mcp_last_used', now()->toIso8601String());

        $batch = array_is_list($payload);
        $replies = array_values(array_filter(array_map(fn ($m) => $this->reply($m), $batch ? $payload : [$payload])));
        if (! $replies) {
            return response('', 202);
        }

        return response()->json($batch ? $replies : $replies[0], 200, [], JSON_UNESCAPED_UNICODE);
    }

    private function reply(mixed $m): ?array
    {
        if (! is_array($m) || ! is_string($m['method'] ?? null)) {
            return $this->error($m['id'] ?? null, -32600, 'Invalid request');
        }
        if (! array_key_exists('id', $m)) {
            return null; // a notification, such as notifications/initialized
        }
        $id = $m['id'];
        $params = is_array($m['params'] ?? null) ? $m['params'] : [];

        return match ($m['method']) {
            'initialize' => $this->result($id, [
                'protocolVersion' => in_array($params['protocolVersion'] ?? null, self::VERSIONS, true) ? $params['protocolVersion'] : self::VERSIONS[0],
                'capabilities' => ['tools' => ['listChanged' => false]],
                'serverInfo' => ['name' => 'fobsdev', 'title' => 'FobsDev, gestion du travail', 'version' => '1.0.0'],
                'instructions' => 'Admin of FobsDev, the freelance web developer business of Boreil Fobasso in Cameroon. You can do everything the owner does in the admin. '
                    .'Start with `today`. Work is organised by project, like Notion: a project is client work (with price and payments) or internal (no client); '
                    .'every task belongs to a project, a lead (business to win) or a quote request. `tasks_by_project` shows them all. '
                    .'Tasks are written like sprint tickets (description, status, priority, type, estimate in hours, sub-tasks); a project’s work is planned in sprints (`list_sprints`), the rest waits in its backlog. '
                    .'Use `get` for the full record. Write task titles, notes and journal entries in French. Dates are YYYY-MM-DD; amounts are in the currency given by `today`. '
                    .'Ask the owner before any `delete`.',
            ]),
            'ping' => $this->result($id, new \stdClass),
            'tools/list' => $this->result($id, ['tools' => collect($this->tools->all())->map(fn ($t, $name) => [
                'name' => $name, 'description' => $t[0], 'inputSchema' => $t[1],
                'annotations' => match ($t[3]) {
                    'read' => ['readOnlyHint' => true],
                    'add' => ['readOnlyHint' => false, 'destructiveHint' => false],
                    default => ['readOnlyHint' => false, 'destructiveHint' => true], // changes and deletions overwrite
                } + ['openWorldHint' => str_contains($name, 'portfolio') || $name === 'send_test_notification'],
            ])->values()->all()]),
            'tools/call' => $this->call($id, (string) ($params['name'] ?? ''), is_array($params['arguments'] ?? null) ? $params['arguments'] : []),
            default => $this->error($id, -32601, 'Method not found'),
        };
    }

    private function call(mixed $id, string $name, array $args): array
    {
        $tool = $this->tools->all()[$name] ?? null;
        if (! $tool) {
            return $this->error($id, -32602, "Unknown tool: $name");
        }

        try {
            $out = $tool[2]($args);
        } catch (ValidationException $e) {
            return $this->failed($id, implode("\n", $e->validator->errors()->all()));
        } catch (ModelNotFoundException) {
            return $this->failed($id, 'Not found.');
        } catch (\Throwable $e) {
            report($e);

            return $this->failed($id, 'Server error, nothing was saved.');
        }

        return $this->result($id, ['content' => [['type' => 'text', 'text' => json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)]]]);
    }

    private function failed(mixed $id, string $text): array
    {
        return $this->result($id, ['content' => [['type' => 'text', 'text' => $text]], 'isError' => true]);
    }

    private function result(mixed $id, mixed $result): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    }

    private function error(mixed $id, int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }
}
