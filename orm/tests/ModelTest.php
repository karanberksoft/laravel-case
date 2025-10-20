<?php

declare(strict_types=1);

use ORM\Database;
use ORM\Models\User;
use ORM\Models\Post;
use PHPUnit\Framework\TestCase;

final class ModelTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require __DIR__ . '/../../vendor/autoload.php';
        Database::configure([
            'driver' => 'sqlite',
            'database' => ':memory:',
        ]);
        $pdo = Database::connection();
        $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, email TEXT, status TEXT, age INTEGER, created_at TEXT)');
        $pdo->exec('CREATE TABLE posts (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, title TEXT, content TEXT, created_at TEXT)');
    }

    public function testBasicCrudAndRelations(): void
    {
        $ali = User::create(['name' => 'Ali', 'email' => 'ali@example.com', 'status' => 'active', 'age' => 25]);
        $this->assertIsInt($ali->id);

        $found = User::find($ali->id);
        $this->assertSame('Ali', $found->name);

        User::update($ali->id, ['name' => 'Veli']);
        $this->assertSame('Veli', User::find($ali->id)->name);

        // Posts
        $pdo = Database::connection();
        $stmt = $pdo->prepare('INSERT INTO posts (user_id, title, content, created_at) VALUES (?, ?, ?, CURRENT_TIMESTAMP)');
        $stmt->execute([$ali->id, 'Title', 'Content']);

        $posts = Post::with('user')->get();
        $this->assertCount(1, $posts);
        $this->assertSame($ali->id, $posts[0]->user->id);

        $this->assertGreaterThan(0, User::where('status', 'active')->count());
        $this->assertTrue(User::where('status', 'active')->exists());

        User::delete($ali->id);
        $this->assertNull(User::find($ali->id));
    }
}


