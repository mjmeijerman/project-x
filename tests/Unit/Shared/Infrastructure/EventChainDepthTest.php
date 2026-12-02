<?php

declare(strict_types=1);

use Credentia\Shared\Application\ChainGuard;
use Credentia\Shared\Domain\Exception\EventChainTooDeep;
use Credentia\Shared\Domain\Id;
use Credentia\Shared\Infrastructure\CommandHandlerRegistry;
use Credentia\Shared\Infrastructure\IlluminateCommandBus;
use Credentia\Shared\Infrastructure\IlluminateEventDispatcher;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Events\Dispatcher as IlluminateDispatcher;
use Mockery\MockInterface;
use Psr\Log\NullLogger;
use Tests\Support\CyclicCommand;
use Tests\Support\CyclicCommandHandler;
use Tests\Support\FakeCorrelationContext;
use Tests\Support\TestDomainEvent;

/*
 * The depth guard, proven with a chain that leads back to itself.
 *
 * No Laravel bootstrap: the inner dispatcher and the container are mocks, which is
 * exactly the shape the guard has to survive.
 */

afterEach(function (): void {
    Mockery::close();
});

it('counts a dispatch and unwinds it after the listeners ran', function (): void {
    /** @var MockInterface&IlluminateDispatcher $inner */
    $inner = Mockery::mock(IlluminateDispatcher::class);
    $inner->shouldReceive('dispatch')->once();

    $guard = new ChainGuard(3);
    $dispatcher = new IlluminateEventDispatcher($inner, $guard, new FakeCorrelationContext(Id::generate()), new NullLogger);

    $dispatcher->dispatch(new TestDomainEvent('enrollment.test'));

    expect($dispatcher->depth())->toBe(0);
});

it('throws EventChainTooDeep when an event leads back to itself', function (): void {
    /** @var MockInterface&IlluminateDispatcher $inner */
    $inner = Mockery::mock(IlluminateDispatcher::class);

    $guard = new ChainGuard(3);
    $dispatcher = new IlluminateEventDispatcher($inner, $guard, new FakeCorrelationContext(Id::generate()), new NullLogger);
    $event = new TestDomainEvent('enrollment.cyclic');

    $inner->shouldReceive('dispatch')->andReturnUsing(function () use (&$dispatcher, $event): void {
        $dispatcher->dispatch($event);
    });

    expect(fn () => $dispatcher->dispatch($event))->toThrow(EventChainTooDeep::class)
        ->and($guard->depth())->toBe(0);
});

it('counts a command as one step, so event -> command -> event hits the guard', function (): void {
    /** @var MockInterface&IlluminateDispatcher $inner */
    $inner = Mockery::mock(IlluminateDispatcher::class);

    $guard = new ChainGuard(3);
    $correlation = new FakeCorrelationContext(Id::generate());
    $dispatcher = new IlluminateEventDispatcher($inner, $guard, $correlation, new NullLogger);
    $event = new TestDomainEvent('enrollment.cyclic');

    $handler = new CyclicCommandHandler($dispatcher, $event);

    /** @var MockInterface&Container $container */
    $container = Mockery::mock(Container::class);
    $container->shouldReceive('make')->andReturn($handler);

    $registry = new CommandHandlerRegistry;
    $registry->register(CyclicCommand::class, CyclicCommandHandler::class);

    $bus = new IlluminateCommandBus($container, $registry, $guard, $correlation, new NullLogger);

    $inner->shouldReceive('dispatch')->andReturnUsing(function () use ($bus): void {
        $bus->dispatch(new CyclicCommand);
    });

    expect(fn () => $dispatcher->dispatch($event))->toThrow(EventChainTooDeep::class)
        ->and($guard->depth())->toBe(0);
});
