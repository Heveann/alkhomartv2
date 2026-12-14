<?php
require 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$product = App\Models\Product::first();
echo "Product ID: " . $product->id;

$user = App\Models\User::first();
$token = $user->createToken('test')->plainTextToken;

$request = Illuminate\Http\Request::create('/api/admin/pos/checkout', 'POST', ['items' => [['product_id'=> $product->id, 'quantity'=>1]]]);
$request->headers->set('Accept', 'application/json');
$request->headers->set('Authorization', 'Bearer ' . $token);

$response = app()->handle($request);
echo "\nResponse: " . $response->getContent();
