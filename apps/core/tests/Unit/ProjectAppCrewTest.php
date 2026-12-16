<?php

namespace Tests\Unit;

use InvalidArgumentException;
use Kampilo\Contracts\ProjectApp;
use Kampilo\Contracts\ProjectAppRegistry;
use PHPUnit\Framework\TestCase;

final class ProjectAppCrewTest extends TestCase
{
    public function test_a_registered_app_can_declare_independent_crew_actions(): void
    {
        $registry = new ProjectAppRegistry;
        $app = $this->app(['read' => 'demo.crew.read', 'add' => 'demo.crew.add', 'participation' => 'demo.crew.edit']);
        $registry->register($app);
        self::assertSame($app, $registry->get('kampilo.demo'));
        self::assertSame('demo.crew.edit', $registry->bySlug('demo')?->crew['participation']);
    }

    public function test_app_and_role_management_cannot_be_registered_as_crew_project_actions(): void
    {
        $registry = new ProjectAppRegistry;
        $this->expectException(InvalidArgumentException::class);
        $registry->register($this->app(['read' => 'demo.open', 'add' => 'demo.roles.manage', 'participation' => 'demo.crew.edit']));
    }

    /** @param array{read:string,add:string,participation:string} $crew */
    private function app(array $crew): ProjectApp
    {
        return new ProjectApp('kampilo.demo', 'demo', 'Demonstratie', 'demo.open', 'demo.roles.manage', 'demo.roles.delegate',
            'demo.archive.read', ['member' => ['label' => 'Lid', 'actions' => ['demo.crew.read' => 'Lezen',
                'demo.crew.add' => 'Toevoegen', 'demo.crew.edit' => 'Deelname wijzigen']]], crew: $crew);
    }
}
