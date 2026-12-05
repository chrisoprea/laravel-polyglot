## Laravel Polyglot

Laravel Polyglot moves a Laravel application to Laravel Go and Laravel Rust one operation at a time. Each operation is declared once in a protobuf contract; PHP keeps serving it until configuration routes it to a native implementation. Activate the `laravel-polyglot-development` skill for any work on contracts, handlers, routing, canaries, shadows, asynchronous operations or the Laravel Go and Laravel Rust side.

### Rules

- Call operations, never implementations: use `Polyglot::call()`, `Polyglot::dispatch()` or an `OperationCall` injected with `#[Operation('domain.service.action')]`. Do not call a `#[Handles]` class directly from application code.
- Operation ids are explicit and stable (`billing.invoice.find`), declared in the contract with `option (polyglot.options.v1.operation)`. Never derive them from class or method names, and never rename one that is routed.
- Contracts live in `contracts/` and are the source of truth. After changing a `.proto` file, run `buf lint`, `buf breaking`, `buf generate` and rebuild `gen/php/descriptor.json`. Never edit generated code in `gen/`.
- Move traffic only in `config/polyglot.php` (`routing`), never with conditionals in code.
- Map domain exceptions with `#[MapError]` so every runtime returns the same error code and reason.
- Shadow only operations whose contract declares `shadow_safe: true`.
- Native code (Laravel Go, Laravel Rust) depends only on generated code and its framework, never on the bridge.

### Example

@verbatim
<code-snippet name="A PHP implementation and a call to its operation" lang="php">
use Polyglot\Bridge\Attributes\Handles;
use Polyglot\Bridge\Attributes\MapError;
use Polyglot\Bridge\Core\Error\ErrorCode;
use Polyglot\Bridge\Laravel\Facades\Polyglot;

#[Handles('billing.invoice.find')]
#[MapError(ModelNotFoundException::class, ErrorCode::NotFound, 'invoice.not_found')]
class FindInvoice
{
    public function __invoke(FindRequest $request): FindResponse
    {
        $invoice = Invoice::findOrFail($request->getInvoiceId());

        return new FindResponse(['invoice_id' => $invoice->id, 'total_cents' => $invoice->total_cents]);
    }
}

$response = Polyglot::call('billing.invoice.find', new FindRequest(['invoice_id' => $id]));
</code-snippet>
@endverbatim

### Commands

- `php artisan polyglot:list` shows operations, routes, handlers and listeners.
- `php artisan polyglot:doctor --ping` checks the configuration and the native endpoints.
- `php artisan polyglot:inventory --check` fails when `polyglot.inventory.yaml` is out of date.
- `php artisan polyglot:cache` caches the registry. Run `polyglot:clear` after adding a contract or a `#[Handles]` class if the cache is in use.
