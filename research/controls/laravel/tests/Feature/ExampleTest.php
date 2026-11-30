<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_seeded_list_and_detail(): void
    {
        $this->withoutVite();
        $this->get('/tasks')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Tasks/Index')->has('tasks', 20)->where('tasks.0.id', 1)->where('tasks.19.id', 20));
        $this->get('/tasks/3')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Tasks/Show')->where('task.completed', true));
        $this->get('/tasks/99')->assertNotFound();
    }
}
