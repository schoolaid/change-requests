<?php

namespace Said\ChangeRequests\Tests\Concerns;

use Said\ChangeRequests\Contracts\AuthorizerInterface;
use Said\ChangeRequests\Contracts\OrganizationDirectoryInterface;
use Said\ChangeRequests\DataTransferObjects\Organization;
use Said\ChangeRequests\Support\AllowAuthenticatedAuthorizer;

/**
 * Enciende las rutas SAID antes de bootear el provider (se registran al cargar `routes/api.php`)
 * y bindea un authorizer que gestiona todas las organizaciones y un directorio con
 * `org-1` «Org uno» y `org-2` «Org dos».
 *
 * Es un trait y no una subclase de TestCase: Pest no deja que un archivo de `Feature/` use otra
 * clase base que la de `tests/Pest.php`. Se aplica con `uses(EnablesSaidRoutes::class)`; Testbench
 * llama a `setUpEnablesSaidRoutes()` al montar los traits.
 */
trait EnablesSaidRoutes
{
    protected function setUpEnablesSaidRoutes(): void
    {
        $this->app->instance(AuthorizerInterface::class, new class extends AllowAuthenticatedAuthorizer {
            public function canManageAllOrganizations(mixed $user): bool
            {
                return $user !== null;
            }
        });

        $this->app->instance(OrganizationDirectoryInterface::class, new class implements OrganizationDirectoryInterface {
            /** @var list<Organization> */
            private array $organizations;

            public function __construct()
            {
                $this->organizations = [new Organization('org-1', 'Org uno'), new Organization('org-2', 'Org dos')];
            }

            public function search(?string $term = null, int $limit = 200): array
            {
                return array_slice($this->organizations, 0, $limit);
            }

            public function find(string $id): ?Organization
            {
                foreach ($this->organizations as $organization) {
                    if ($organization->id === $id) {
                        return $organization;
                    }
                }

                return null;
            }
        });
    }

    /**
     * El array completo y no solo `enabled`: `mergeConfigFrom` mezcla a un nivel, así que una
     * clave parcial dejaría `said_route` sin prefijo ni middleware.
     */
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('change-requests.said_route', [
            'enabled' => true,
            'prefix' => 'web-api/said/change-requests',
            'middleware' => ['web', 'auth'],
        ]);
    }
}
