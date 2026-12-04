<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Course;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\Organization;
use App\Models\Setting;
use App\Services\LeadService;
use App\Support\Tenant;
use App\Support\Upload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/** Public lead form (ad landing page) + its admin settings and request list. */
class ApplyController extends Controller
{
    protected function org(string $slug): Organization
    {
        $org = Organization::where('slug', $slug)->where('is_active', true)->firstOrFail();

        return $org;
    }

    public function show(string $slug)
    {
        $org = $this->org($slug);

        return Tenant::run($org, function () use ($org) {
            abort_unless(Setting::get('apply.enabled') === '1', 404);

            return view('apply.form', [
                'org' => $org,
                'title' => Setting::get('apply.title', __('Оставьте заявку — мы свяжемся с вами')),
                'courses' => Course::where('status', 'active')->orderBy('name')->pluck('name', 'id'),
                'askCourse' => Setting::get('apply.ask_course') === '1',
                'hasLogo' => (bool) $org->logo_path,
            ]);
        });
    }

    public function submit(Request $request, string $slug, LeadService $leads)
    {
        $org = $this->org($slug);

        return Tenant::run($org, function () use ($request, $org, $leads) {
            abort_unless(Setting::get('apply.enabled') === '1', 404);
            // honeypot: bots fill the hidden "website" field
            if ($request->filled('website')) {
                return redirect()->route('apply.thanks', $org->slug);
            }
            $d = $request->validate([
                'name' => 'required|string|max:100',
                'phone' => ['required', 'string', 'max:32', 'regex:/^[+\d\s\-()]{7,20}$/'],
                'course_id' => 'nullable|integer',
                'comment' => 'nullable|string|max:1000',
                'utm_source' => 'nullable|string|max:150', 'utm_medium' => 'nullable|string|max:150',
                'utm_campaign' => 'nullable|string|max:150', 'utm_content' => 'nullable|string|max:150', 'utm_term' => 'nullable|string|max:150',
            ]);

            $phone = Lead::normalizePhone($d['phone']);
            if (! Lead::where('phone', $phone)->where('created_at', '>=', now()->subMinutes(10))->exists()) {
                $source = LeadSource::firstOrCreate(['name' => 'Target']);
                $leads->create([
                    'first_name' => $d['name'], 'phone' => $d['phone'], 'source_id' => $source->id,
                    'course_id' => ! empty($d['course_id']) ? Course::whereKey($d['course_id'])->value('id') : null,
                    'branch_id' => Branch::active()->orderBy('id')->value('id'),
                    'comment' => $d['comment'] ?? null,
                    'utm_source' => $d['utm_source'] ?? null, 'utm_medium' => $d['utm_medium'] ?? null, 'utm_campaign' => $d['utm_campaign'] ?? null,
                    'utm_content' => $d['utm_content'] ?? null, 'utm_term' => $d['utm_term'] ?? null,
                ]);
            }

            return redirect()->route('apply.thanks', $org->slug);
        });
    }

    public function thanks(string $slug)
    {
        $org = $this->org($slug);

        return Tenant::run($org, fn () => view('apply.thanks', ['org' => $org, 'text' => Setting::get('apply.thanks', __('Спасибо! Мы скоро свяжемся с вами.'))]));
    }

    public function logo(string $slug)
    {
        $org = $this->org($slug);
        abort_unless($org->logo_path && Storage::disk('local')->exists($org->logo_path), 404);

        return Storage::disk('local')->response($org->logo_path, null, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'public, max-age=3600']);
    }

    // ---- admin ----------------------------------------------------------

    public function settings()
    {
        Gate::authorize('leads.manage');
        $org = Tenant::organization();
        $source = LeadSource::where('name', 'Target')->first();

        return view('apply.settings', [
            'org' => $org, 'url' => route('apply.show', $org->slug),
            'enabled' => Setting::get('apply.enabled') === '1', 'title' => Setting::get('apply.title'), 'thanks' => Setting::get('apply.thanks'),
            'askCourse' => Setting::get('apply.ask_course') === '1',
            'leads' => $source ? Lead::with('course', 'status')->where('source_id', $source->id)->latest('id')->limit(100)->get() : collect(),
        ]);
    }

    public function save(Request $request)
    {
        Gate::authorize('leads.manage');
        $d = $request->validate(['enabled' => 'nullable|boolean', 'ask_course' => 'nullable|boolean', 'title' => 'nullable|string|max:200', 'thanks' => 'nullable|string|max:300']);
        Setting::put('apply.enabled', ! empty($d['enabled']) ? '1' : '0');
        Setting::put('apply.ask_course', ! empty($d['ask_course']) ? '1' : '0');
        Setting::put('apply.title', $d['title'] ?? null);
        Setting::put('apply.thanks', $d['thanks'] ?? null);

        return back()->with('ok', __('Сохранено'));
    }
}
