<?php

namespace App\Ai\Tools\SiteStudio;

use App\Ai\Support\SiteStudioRun;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use RuntimeException;
use Stringable;

/**
 * A tool of the website editor. Problems are described back to the model so it can try again.
 */
abstract class SiteStudioTool implements Tool
{
    public function __construct(protected SiteStudioRun $run) {}

    abstract protected function run(Request $request): string;

    public function handle(Request $request): Stringable|string
    {
        try {
            $result = $this->run($request);
        } catch (ValidationException $exception) {
            $result = 'Rejected, so nothing from this call was changed. '.collect($exception->errors())
                ->map(fn (array $messages, string $field) => $field.': '.implode(' ', $messages))
                ->take(12)
                ->implode(' | ');
        } catch (QueryException $exception) {
            throw $exception;
        } catch (RuntimeException $exception) {
            $result = 'Not done. '.$exception->getMessage();
        }

        if ($this->run->nearlyOutOfTime()) {
            $result .= "\n\nTime is nearly up. Finish the change you are on, then reply now.";
        }

        return $result;
    }

    protected function text(Request $request, string $key): string
    {
        $value = $request[$key] ?? '';

        return is_scalar($value) ? trim((string) $value) : '';
    }
}
