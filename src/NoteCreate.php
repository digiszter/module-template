<?php

declare(strict_types=1);

namespace SchoolOsExample\Notes;

use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use SchoolOs\ModuleApi\Http\RequestInput;
use SchoolOs\ModuleApi\Http\Responses;
use SchoolOs\ModuleApi\InvalidInput;

/**
 * Példamodul → Jegyzetek, „Új jegyzet”: the htmx form's post. Its route needs the screen's read right and its write
 * right (`example_notes_i`); the host checks both before this runs. The answer is the page's section again (an empty form, the new list) with a toast; wrong
 * input is an {@see InvalidInput} in the user's words (the host shows it as an error toast, 422).
 */
final class NoteCreate implements RequestHandlerInterface
{
    public function __construct(private readonly Notes $notes, private readonly Responses $responses, private readonly ClockInterface $clock)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $input = RequestInput::of($request);
        $title = trim($input->text('title'));
        if ($title === '' || mb_strlen($title) > 120) {
            throw new InvalidInput('A jegyzet címe 1–120 karakter.');
        }
        $this->notes->add($title, $this->clock->now(), $input->text('for_parents') === '1');
        return $this->responses->toast($this->responses->fragment(__DIR__.'/views/parts/section.php', ['notes' => $this->notes->all(), 'canWrite' => true]),
            'ok', 'A jegyzet elkészült.');
    }
}
