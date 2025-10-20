<?php

require __DIR__ . '/vendor/autoload.php';

use ORM\Database;
use ORM\Models\User;
use ORM\Models\Post;

// Configure DB (fallbacks to env vars)
Database::configure([
    'driver' => getenv('DB_CONNECTION') ?: 'sqlite',
    'database' => getenv('DB_DATABASE') ?: __DIR__ . '/database.sqlite',
    'host' => getenv('DB_HOST') ?: '127.0.0.1',
    'port' => getenv('DB_PORT') ?: '3306',
    'username' => getenv('DB_USERNAME') ?: 'root',
    'password' => getenv('DB_PASSWORD') ?: '',
]);

$pdo = Database::connection();

// Prepare demo schema (SQLite)
$pdo->exec('CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT, email TEXT, status TEXT, age INTEGER,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP
)');

$pdo->exec('CREATE TABLE IF NOT EXISTS posts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER, title TEXT, content TEXT, created_at TEXT,
    FOREIGN KEY(user_id) REFERENCES users(id)
)');

// Clean demo data
$pdo->exec('DELETE FROM posts');
$pdo->exec('DELETE FROM users');

// Create
$ali = User::create(['name' => 'Ali', 'email' => 'ali@gmail.com', 'status' => 'active', 'age' => 25]);
$veli = User::create(['name' => 'Veli', 'email' => 'veli@gmail.com', 'status' => 'inactive', 'age' => 30]);

// Posts
$pdo->prepare('INSERT INTO posts (user_id, title, content, created_at) VALUES (?, ?, ?, CURRENT_TIMESTAMP)')
    ->execute([$ali->id, 'Hello', 'Content']);
$pdo->prepare('INSERT INTO posts (user_id, title, content, created_at) VALUES (?, ?, ?, CURRENT_TIMESTAMP)')
    ->execute([$ali->id, 'World', 'Content 2']);

// Read
$found = User::find($ali->id);
echo "Found: " . $found->toJson() . PHP_EOL;

// Fluent builder
$active = User::where('status', 'active')
    ->where('age', '>', 18)
    ->orderBy('created_at', 'desc')
    ->limit(10)
    ->get();
echo "Active users: " . json_encode(array_map(fn($u) => $u->toArray(), $active)) . PHP_EOL;

// Update
User::update($ali->id, ['name' => 'Ali Updated']);
echo "Updated: " . User::find($ali->id)->toJson() . PHP_EOL;

// Relations
$postHello = Post::where('title', 'Hello')->first();
echo "Post 'Hello' user: " . ($postHello?->user()?->toJson() ?: 'null') . PHP_EOL;

// Eager load
$posts = Post::with('user')->get();
echo "Posts with user: " . json_encode(array_map(function ($p) {
    return [
        'id' => $p->id,
        'title' => $p->title,
        'user' => $p->user?->toArray(),
    ];
}, $posts)) . PHP_EOL;

// Shortcuts
echo "User count: " . User::where('status', 'active')->count() . PHP_EOL;
echo "Any inactive? " . (User::where('status', 'inactive')->exists() ? 'yes' : 'no') . PHP_EOL;


