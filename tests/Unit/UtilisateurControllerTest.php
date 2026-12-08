<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\UtilisateurController;
use App\Utils\Config;
use App\Utils\DatabaseFactory;
use flight\database\SimplePdo;
use flight\Engine;
use flight\net\Request;
use flight\Session;
use flight\util\Collection;
use PHPUnit\Framework\TestCase;

class UtilisateurControllerTest extends TestCase
{
    private SimplePdo $db;
    private \stdClass $rendered;

    protected function setUp(): void
    {
        $this->db = DatabaseFactory::create(new Config(['database' => ['driver' => 'sqlite', 'file_path' => ':memory:']]));
        $this->db->exec('CREATE TABLE role (id_role INTEGER PRIMARY KEY, libelle TEXT)');
        $this->db->exec('CREATE TABLE utilisateur (id_utilisateur INTEGER PRIMARY KEY, nom TEXT, prenom TEXT, email TEXT, mot_de_passe TEXT, id_role INTEGER REFERENCES role(id_role))');
        $this->db->exec("INSERT INTO role VALUES (1, 'ADMIN'), (2, 'EMPLOYE')");
        $statement = $this->db->prepare('INSERT INTO utilisateur VALUES (?, ?, ?, ?, ?, ?)');
        for ($id = 1; $id <= 25; $id++) {
            $statement->execute([$id, 'Même nom', 'Même prénom', 'test' . $id . '@example.test', 'unused', $id === 1 ? 1 : 2]);
        }
    }

    private function render(mixed $page): void
    {
        $app = new Engine();
        $request = new Request(['base' => '/', 'url' => '', 'type' => 'text/html', 'method' => 'GET', 'query' => new Collection(['page' => $page])]);
        $app->map('request', static fn () => $request);
        $app->map('render', function (string $name, mixed $data): void {
            self::assertSame('utilisateurs/index.php', $name);
            $this->rendered = (object) $data;
        });
        $session = $this->createMock(Session::class);
        $session->method('get')->willReturn(['id' => 1]);
        (new UtilisateurController($app, $this->db, $session, new Config(['app' => ['base_url' => '/helpdesk/']])))->index();
    }

    public function testPagesAreBoundedAndEqualNamesHaveStableOrdering(): void
    {
        $this->render('1');
        self::assertCount(20, $this->rendered->utilisateurs);
        self::assertSame(range(1, 20), array_column($this->rendered->utilisateurs, 'id_utilisateur'));
        self::assertSame(25, $this->rendered->total);
        self::assertSame(2, $this->rendered->nombrePages);
        self::assertSame('/helpdesk/utilisateurs', $this->rendered->urlListe);
        self::assertArrayNotHasKey('mot_de_passe', $this->rendered->utilisateurs[0]);
        $this->render('2');
        self::assertSame(range(21, 25), array_column($this->rendered->utilisateurs, 'id_utilisateur'));
    }

    public function testInvalidPagesAndLargeOffsetsCannotExposeAllAccounts(): void
    {
        foreach (['0', '-1', '1 OR 1=1', ['2'], null] as $page) {
            $this->render($page);
            self::assertSame(1, $this->rendered->page);
            self::assertCount(20, $this->rendered->utilisateurs);
        }
        $this->render(str_repeat('9', 100));
        self::assertSame(2, $this->rendered->page);
        self::assertCount(5, $this->rendered->utilisateurs);
    }

    public function testEmptyListHasOneValidPage(): void
    {
        $this->db->exec('DELETE FROM utilisateur');
        $this->render('2');
        self::assertSame([], $this->rendered->utilisateurs);
        self::assertSame(0, $this->rendered->total);
        self::assertSame(1, $this->rendered->page);
        self::assertSame(1, $this->rendered->nombrePages);
    }
}
