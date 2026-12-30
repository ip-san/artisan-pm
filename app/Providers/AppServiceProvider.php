<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Setting;
use App\Models\User;
use App\Policies\CalendarPolicy;
use App\Policies\GanttPolicy;
use App\Rules\RequiredPasswordCharacterClasses;
use App\Support\Attachments\AttachmentUploader;
use App\Support\Mail\PublicUrl;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

final class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Implicit lazy loading is an exception outside production: an N+1
        // introduced in a Blade template or a policy is otherwise invisible
        // until someone counts queries. Production keeps lazy loading rather
        // than turning a missed eager load into a 500 for a user; the whole
        // test suite runs clean under this, so anything it catches locally is
        // new. Use loadMissing()/load() to resolve a relation explicitly.
        Model::preventLazyLoading(! $this->app->isProduction());

        Gate::before(fn (User $user, string $ability) => $user->is_admin ? true : null);

        // dompdf writes its temporary files to temp_dir (under storage/, as
        // a shared host's system temp directory may be off-limits under
        // open_basedir) but never creates the directory itself.
        $this->app->resolving('dompdf.options', function (mixed $options): void {
            if (is_array($options) && is_string($options['temp_dir'] ?? null)) {
                File::ensureDirectoryExists($options['temp_dir']);
            }
        });

        $this->registerApiKeyGuard();

        // Links built outside a web request (queued mails, scheduled jobs)
        // follow the host_name/protocol settings when they are set.
        if ($this->app->runningInConsole()) {
            PublicUrl::apply();
        }

        Queue::before(fn () => PublicUrl::apply());

        // Calendar and Gantt have no backing Eloquent model for Gate's
        // usual class-name-based policy auto-discovery to key off of, so
        // their abilities are registered explicitly here instead.
        Gate::define('viewCalendar', [CalendarPolicy::class, 'view']);
        Gate::define('viewCalendarGlobally', [CalendarPolicy::class, 'viewGlobally']);
        Gate::define('viewGantt', [GanttPolicy::class, 'view']);
        Gate::define('viewGanttGlobally', [GanttPolicy::class, 'viewGlobally']);

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)->by($request->user()?->id ?: $request->ip()));

        // Redmine's Attachment#author: every new attachment records who
        // uploaded it, from the request's user (API guards included), unless
        // the code creating it already named someone.
        Media::creating(function (Media $media): void {
            if ($media->getCustomProperty(AttachmentUploader::PROPERTY) === null) {
                $userId = request()->user()?->id ?? auth()->id();

                if ($userId !== null) {
                    $media->setCustomProperty(AttachmentUploader::PROPERTY, $userId);
                }
            }
        });

        // Matches Redmine's password_min_length and
        // password_required_char_classes settings — re-read from Setting
        // (cached, so this is cheap) on every call rather than once at boot,
        // so an admin's change takes effect immediately.
        Password::defaults(fn () => Password::min((int) Setting::get('password_min_length', 8))
            ->rules([new RequiredPasswordCharacterClasses]));
    }

    /**
     * Matches Redmine's three API-key acceptance paths (checked in this
     * same precedence order in ApplicationController#find_current_user):
     * a `key=` query parameter, an `X-Redmine-API-Key` header, or the
     * username slot of HTTP Basic auth (`curl -u APIKEY:` with any/blank
     * password) — the third lets existing HTTP-Basic-aware tooling use
     * the key without knowing about Redmine's own header convention.
     *
     * Unlike Sanctum-style hashed-token lookups, this is a plain indexed
     * WHERE on a random 160-bit value — not constant-time, but the same
     * tradeoff every other unique-index credential lookup in this app
     * (password reset tokens, etc.) already makes; a timing attack against
     * a keyspace this large isn't practical.
     */
    private function registerApiKeyGuard(): void
    {
        Auth::viaRequest('api-key', function (Request $request) {
            $key = $request->query('key') ?? $request->header('X-Redmine-API-Key') ?? $request->getUser();

            if (! is_string($key) || $key === '') {
                return null;
            }

            return User::query()->where('api_key', $key)->first();
        });
    }
}
