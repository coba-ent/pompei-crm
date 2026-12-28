<?php

namespace Tests\Feature\Reclamos;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Mensajeria\PreparaMensajeria;

/**
 * Spec 134 — Mercado Libre de mentira para los reclamos. Un solo `Http::fake` con estado mutable: los fakes de Laravel
 * se apilan y el primero que coincide gana.
 */
trait SimulaReclamosMl
{
    use PreparaMensajeria;

    /** @var array<int, array<string, mixed>> reclamos por id, como los devuelve /claims/{id} */
    protected array $mlReclamos = [];

    /** @var array<int, array<string, mixed>> */
    protected array $mlDetalles = [];

    /** @var array<int, list<array<string, mixed>>> */
    protected array $mlMensajes = [];

    protected bool $mlCaido = false;

    protected int $mlCodigoEnvio = 201;

    protected int $mlCodigoSubida = 200;

    protected function simularMl(): void
    {
        Http::fake(function (Request $r) {
            if ($this->mlCaido) {
                return Http::response(['message' => 'internal'], 500);
            }

            $ruta = parse_url($r->url(), PHP_URL_PATH);

            if ($r->method() === 'POST' && preg_match('#/claims/(\d+)/attachments$#', $ruta)) {
                return $this->mlCodigoSubida === 200
                    ? Http::response(['user_id' => 1, 'filename' => 'ml_'.uniqid().'.pdf'], 200)
                    : Http::response(['message' => 'invalid file'], $this->mlCodigoSubida);
            }

            if ($r->method() === 'POST' && preg_match('#/claims/(\d+)/actions/send-message$#', $ruta, $m)) {
                if ($this->mlCodigoEnvio === 201) {
                    $this->mlMensajes[(int) $m[1]][] = [
                        'sender_role' => 'respondent', 'receiver_role' => $r['receiver_role'], 'message' => $r['message'],
                        'attachments' => [], 'date_created' => now('America/Argentina/Buenos_Aires')->format('Y-m-d\TH:i:s.vP'),
                        'message_date' => now('America/Argentina/Buenos_Aires')->format('Y-m-d\TH:i:s.vP'), 'stage' => 'claim',
                        'hash' => 'h_'.uniqid(),
                    ];
                }

                return Http::response($this->mlCodigoEnvio === 201 ? [] : ['message' => 'Invalid message input'], $this->mlCodigoEnvio);
            }

            if ($r->method() !== 'GET') {
                return Http::response(['message' => 'no esperado'], 418);
            }

            if (str_ends_with($ruta, '/claims/search')) {
                parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);
                if (! isset($q['status'])) {
                    return Http::response(['message' => 'atLeastOneFilterProvided: at least one filter parameter must be provided'], 400);
                }
                $lista = array_values(array_filter($this->mlReclamos, fn ($c) => ! isset($q['status']) || $c['status'] === $q['status']));

                return Http::response(['data' => $lista, 'paging' => ['total' => count($lista), 'offset' => 0, 'limit' => 100]]);
            }

            if (preg_match('#/claims/reasons/(\w+)$#', $ruta, $m)) {
                return Http::response(['id' => $m[1], 'detail' => 'Llegó dañado']);
            }

            if (preg_match('#/claims/(\d+)/detail$#', $ruta, $m)) {
                return Http::response($this->mlDetalles[(int) $m[1]] ?? ['action_responsible' => 'complainant']);
            }

            if (preg_match('#/claims/(\d+)/affects-reputation$#', $ruta)) {
                return Http::response(['affects_reputation' => 'not_affected', 'has_incentive' => false]);
            }

            if (preg_match('#/claims/(\d+)/messages$#', $ruta, $m)) {
                return Http::response($this->mlMensajes[(int) $m[1]] ?? []);
            }

            if (preg_match('#/claims/(\d+)/returns$#', $ruta)) {
                return Http::response(['status' => 'label_generated']);
            }

            if (preg_match('#/claims/(\d+)/attachments/([^/]+)/download$#', $ruta)) {
                return Http::response('%PDF-1.4 contenido', 200, ['Content-Type' => 'application/pdf']);
            }

            if (preg_match('#/claims/(\d+)$#', $ruta, $m)) {
                return isset($this->mlReclamos[(int) $m[1]]) ? Http::response($this->mlReclamos[(int) $m[1]]) : Http::response(['message' => 'not found'], 404);
            }

            return Http::response(['message' => 'ruta no simulada: '.$ruta], 404);
        });
    }

    /** Un reclamo como lo devuelve Mercado Libre. */
    protected function reclamoMl(int $id, array $cambios = [], array $accionesPompei = []): array
    {
        return array_replace([
            'id' => $id, 'resource_id' => 555000111, 'resource' => 'order', 'status' => 'opened', 'type' => 'mediations',
            'stage' => 'claim', 'reason_id' => 'PDD9947',
            'players' => [
                ['role' => 'complainant', 'type' => 'buyer', 'user_id' => 987, 'available_actions' => []],
                ['role' => 'respondent', 'type' => 'seller', 'user_id' => 1, 'available_actions' => $accionesPompei],
            ],
            'resolution' => null,
            'date_created' => '2026-12-27T10:00:00.000-04:00',
            'last_updated' => '2026-12-27T10:00:00.000-04:00',
        ], $cambios);
    }

    protected function accion(string $accion, bool $obligatoria = false, ?string $vence = null): array
    {
        return ['action' => $accion, 'mandatory' => $obligatoria, 'due_date' => $vence];
    }

    protected function sincronizar(bool $inicial = false): void
    {
        $this->artisan('mercadolibre:sincronizar-reclamos', $inicial ? ['--inicial' => true] : [])->assertSuccessful();
    }
}
