@if(\Illuminate\Support\Facades\App::environment('local') && config('database.default') === 'sqlite' && basename(str_replace('\\', '/', (string) config('database.connections.sqlite.database'))) === 'f05-preview.sqlite')
    <p class="demo-preview-notice" role="status">{{ __('f07.demo_notice') }}</p>
@endif
