<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\PurchaseRecord;
use App\Models\Requisition;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class RoleNavigationTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('roles')]
    public function test_rendered_links_and_form_routes_are_accessible(string $role, string $department, ?string $level = null): void
    {
        $user = $this->account($role, $department, $level);
        $this->actingAs($user);
        $pending = [route('dashboard')];
        $visited = [];
        $broken = [];

        while ($pending !== []) {
            $url = array_shift($pending);
            $path = parse_url($url, PHP_URL_PATH);
            // Previous/next links can generate endless periods; test each page type once.
            $pageKey = preg_replace('~/\d{4}-\d{2}-\d{2}(?=/|$)~', '/:date', $path);
            parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $query);
            // Keep distinct UI tabs, but do not traverse every page or filter value.
            foreach (['tab', 'view', 'section', 'mode'] as $key) {
                if (isset($query[$key]) && is_string($query[$key])) {
                    $pageKey .= '|'.$key.'='.$query[$key];
                }
            }
            if (isset($visited[$pageKey])) {
                continue;
            }
            $visited[$pageKey] = true;
            $response = $this->get($url);
            if ($response->getStatusCode() >= 400) {
                $broken[] = parse_url($url, PHP_URL_PATH).' returned '.$response->getStatusCode();
                continue;
            }
            if ($response->isRedirect()) {
                $destination = $response->headers->get('Location');
                if ($destination && str_starts_with($destination, url('/').'/')) {
                    $pending[] = $destination;
                }
                continue;
            }
            $dom = new DOMDocument;
            $dom->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
            $xpath = new DOMXPath($dom);
            foreach ($xpath->query('//a[@href] | //*[@data-preview-url or @data-download-url]') as $link) {
                foreach (['href', 'data-preview-url', 'data-download-url'] as $attribute) {
                    $target = $link->getAttribute($attribute);
                    if ($this->isLocalTarget($target)) {
                        $pending[] = explode('#', $target, 2)[0];
                    }
                }
            }

            // Check the exact submitted verb without executing any write or sending mail.
            foreach ($xpath->query('//form[@action]') as $form) {
                $action = $form->getAttribute('action');
                if (! $this->isLocalTarget($action)) {
                    continue;
                }
                $method = strtoupper($form->getAttribute('method') ?: 'GET');
                $spoofed = $xpath->query('.//input[@name="_method"]/@value', $form)->item(0);
                if ($method === 'POST' && $spoofed) {
                    $method = strtoupper($spoofed->nodeValue);
                }
                try {
                    $router = app('router');
                    $request = Request::create($action, $method);
                    $request->setUserResolver(fn () => $user);
                    $matched = $router->getRoutes()->match($request);
                    $request->setRouteResolver(fn () => $matched);
                    $accessMiddleware = array_filter(
                        $router->gatherRouteMiddleware($matched),
                        fn ($middleware) => is_string($middleware) && str_starts_with($middleware, 'App\\Http\\Middleware\\'),
                    );
                    app(Pipeline::class)->send($request)->through($accessMiddleware)->then(fn () => response()->noContent());
                } catch (HttpExceptionInterface $exception) {
                    $broken[] = "$path displayed a $method form for $action (".$exception->getStatusCode().').';
                }
                if ($method === 'GET') {
                    $pending[] = $action;
                }
            }
        }

        $this->assertGreaterThan(10, count($visited));
        $this->assertSame([], $broken, $role.' / '.$department.' displayed restricted or broken links.');
    }

    private function isLocalTarget(string $url): bool
    {
        return str_starts_with($url, url('/').'/') || $url === url('/')
            || (str_starts_with($url, '/') && ! str_starts_with($url, '//'));
    }

    public static function roles(): array
    {
        return [
            'director' => [User::ROLE_DIRECTOR, 'management'],
            'managing director' => [User::ROLE_MANAGING_DIRECTOR, 'management'],
            'office administrator' => [User::ROLE_OFFICE_ADMIN, 'administration'],
            'human resources' => [User::ROLE_HR, 'hr'],
            'front desk' => [User::ROLE_RECEPTION, 'reception'],
            'business development' => [User::ROLE_BUSINESS_ADMIN, 'business-development'],
            'IT officer' => [User::ROLE_DEPARTMENT_USER, 'it', User::LEVEL_OFFICER],
            'MIS officer' => [User::ROLE_DEPARTMENT_USER, 'mis', User::LEVEL_OFFICER],
            'GIS head' => [User::ROLE_DEPARTMENT_USER, 'gis', User::LEVEL_HEAD],
            'staff member' => [User::ROLE_DEPARTMENT_USER, 'survey'],
            'trainee' => [User::ROLE_DEPARTMENT_USER, 'survey', User::LEVEL_TRAINEE],
            'intern' => [User::ROLE_DEPARTMENT_USER, 'survey', User::LEVEL_INTERN],
        ];
    }

    public function test_it_can_read_and_print_only_it_purchase_records(): void
    {
        $it = $this->account(User::ROLE_DEPARTMENT_USER, 'it', User::LEVEL_OFFICER);
        $mis = $this->account(User::ROLE_DEPARTMENT_USER, 'mis', User::LEVEL_OFFICER);
        $finance = $this->account(User::ROLE_OFFICE_ADMIN, 'administration');

        $itRecord = $this->purchase('IT device purchase', $it->department_id);
        $other = $this->purchase('MIS confidential purchase', $mis->department_id);
        $unassigned = $this->purchase('Unassigned purchase', null);
        $requisition = Requisition::query()->create([
            'requisition_number' => 'REQ-IT-TEST',
            'title' => 'IT device requisition',
            'department_id' => $it->department_id,
            'requested_by' => $it->id,
        ]);
        $linked = $this->purchase('Purchase from IT requisition', null);
        $linked->update(['requisition_id' => $requisition->id]);

        $this->actingAs($it)->get(route('suppliers.index'))->assertOk()->assertSee(route('purchases.index'), false);
        $this->get(route('purchases.index'))->assertOk()
            ->assertSee($itRecord->title)->assertSee($linked->title)
            ->assertDontSee($other->title)->assertDontSee($unassigned->title)->assertDontSee('New Purchase');

        foreach ([$itRecord, $linked] as $record) {
            $this->get(route('purchases.show', $record))->assertOk()->assertSee($record->title)->assertDontSee('Edit Purchase');
            $this->get(route('purchases.print', $record))->assertOk();
        }
        foreach ([$other, $unassigned] as $record) {
            $this->get(route('purchases.show', $record))->assertForbidden();
            $this->get(route('purchases.print', $record))->assertForbidden();
        }
        $this->get(route('purchases.create'))->assertForbidden();
        $this->get(route('purchases.edit', $itRecord))->assertForbidden();
        $this->post(route('purchases.store'), [])->assertForbidden();
        $this->put(route('purchases.update', $itRecord), [])->assertForbidden();
        $this->delete(route('purchases.destroy', $itRecord))->assertForbidden();
        $this->get(route('expenses.index'))->assertForbidden();
        $this->get(route('receipts.index'))->assertForbidden();

        $this->actingAs($mis)->get(route('purchases.index'))->assertForbidden();
        $this->get(route('purchases.show', $other))->assertForbidden();

        $this->actingAs($finance)->get(route('receipts.index'))->assertOk();
        $this->get(route('purchases.index'))->assertOk()
            ->assertSee($itRecord->title)->assertSee($other->title)->assertSee($unassigned->title)->assertSee('New Purchase');
    }

    private function purchase(string $title, ?int $department): PurchaseRecord
    {
        return PurchaseRecord::query()->create([
            'purchase_number' => strtoupper(str_replace(' ', '-', $title)),
            'title' => $title,
            'department_id' => $department,
            'status' => PurchaseRecord::STATUS_ORDERED,
            'purchase_date' => today(),
            'amount' => 100,
        ]);
    }

    private function account(string $role, string $department, ?string $level = null): User
    {
        $dept = Department::query()->firstOrCreate(['slug' => $department], [
            'name' => strtoupper($department),
            'is_active' => true,
            'is_it_department' => $department === 'it',
        ]);

        return User::query()->create([
            'name' => 'Test '.str_replace('_', ' ', $role),
            'email' => $role.'.'.$department.'@example.test',
            'password' => 'test-password',
            'role' => $role,
            'level' => $level,
            'department_id' => $dept->id,
            'is_active' => true,
        ]);
    }
}
