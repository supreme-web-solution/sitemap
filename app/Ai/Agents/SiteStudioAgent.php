<?php

namespace App\Ai\Agents;

use App\Ai\Support\SiteStudioRun;
use App\Ai\Tools\SiteStudio\EditSite;
use App\Ai\Tools\SiteStudio\ManageBlogPost;
use App\Ai\Tools\SiteStudio\ManageImage;
use App\Ai\Tools\SiteStudio\ReadContent;
use App\Ai\Tools\SiteStudio\ReadPage;
use App\Ai\Tools\SiteStudio\ReadStyles;
use App\Ai\Tools\SiteStudio\WriteBlock;
use App\Ai\Tools\SiteStudio\WriteCss;
use App\Services\Ai\AiAvailability;
use App\Services\SiteBuilder\SiteStudioPrompt;
use Closure;
use Laravel\Ai\Attributes\CacheInstructions;
use Laravel\Ai\Attributes\CacheToolDefinitions;
use Laravel\Ai\Attributes\MaxSteps;
use Laravel\Ai\Attributes\MaxTokens;
use Laravel\Ai\Attributes\Provider;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasMiddleware;
use Laravel\Ai\Contracts\HasProviderOptions;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Gateway\StepResult;
use Laravel\Ai\PendingStep;
use Laravel\Ai\Promptable;
use Stringable;

/**
 * The website editor behind the editor chat: it reads the website, changes it with tools,
 * checks the result and answers the user.
 */
#[Provider(Lab::Anthropic)]
#[MaxSteps(30)]
#[MaxTokens(20000)]
#[Timeout(180)]
#[CacheInstructions]
#[CacheToolDefinitions]
class SiteStudioAgent implements Agent, HasMiddleware, HasProviderOptions, HasTools
{
    use Promptable;

    public function __construct(protected SiteStudioRun $run) {}

    public function model(): string
    {
        return AiAvailability::anthropicEditorModel();
    }

    public function instructions(): Stringable|string
    {
        return SiteStudioPrompt::instructions();
    }

    public function tools(): iterable
    {
        return [
            new ReadPage($this->run),
            new ReadStyles($this->run),
            new ReadContent($this->run),
            new EditSite($this->run),
            new WriteBlock($this->run),
            new WriteCss($this->run),
            new ManageImage($this->run),
            new ManageBlogPost($this->run),
        ];
    }

    /**
     * Settings the models of this generation understand; older ones are sent none of them.
     *
     * @return array<string, mixed>
     */
    public function providerOptions(Lab|string $provider): array
    {
        if ($provider !== Lab::Anthropic && $provider !== Lab::Anthropic->value) {
            return [];
        }

        $model = $this->model();
        // Reuses the conversation so far on every step of the tool loop.
        $options = ['cache_control' => ['type' => 'ephemeral']];

        if (preg_match('/^claude-(opus-(4-[678]|5)|sonnet-(4-6|5)|haiku-5|fable|mythos)/', $model) === 1) {
            $options['thinking'] = ['type' => 'adaptive'];
            $options['output_config'] = ['effort' => (string) config('services.anthropic.editor_effort', 'medium')];
        }

        // If the model declines a harmless request, the API retries it on another model.
        if (preg_match('/^claude-(opus-5|sonnet-5-5|fable)/', $model) === 1
            && str_contains((string) config('ai.providers.anthropic.anthropic_beta'), 'server-side-fallback')) {
            $options['fallbacks'] = 'default';
        }

        return $options;
    }

    /**
     * Stop between steps when the user cancels or the time is used up.
     *
     * @return list<Closure>
     */
    public function middleware(): array
    {
        return [
            function (PendingStep $step, Closure $next): StepResult {
                if ($step->number > 0 && ($this->run->cancelled() || $this->run->outOfTime())) {
                    $this->run->stoppedEarly = true;

                    return StepResult::stop();
                }

                return $next($step);
            },
        ];
    }
}
