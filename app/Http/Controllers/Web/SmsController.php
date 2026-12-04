<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Group;
use App\Models\Setting;
use App\Models\SmsMessage;
use App\Models\SmsPackageRequest;
use App\Models\SmsTemplate;
use App\Services\SmsService;
use App\Support\Upload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SmsController extends Controller
{
    public function __construct(protected SmsService $sms) {}

    public function index(Request $request)
    {
        Gate::authorize('sms.view');
        $templates = SmsTemplate::orderBy('name')->get();

        return view('sms.index', [
            'balance' => $this->sms->balance(),
            'gateway' => $this->sms->gateway()->name(),
            'templates' => $templates,
            'messages' => SmsMessage::latest('id')->limit(30)->get(),
            'requests' => SmsPackageRequest::with('user')->latest('id')->limit(10)->get(),
            'groups' => Group::orderBy('name')->pluck('name', 'id'),
            'auto' => ['absence' => Setting::get('sms.auto.absence'), 'payment' => Setting::get('sms.auto.payment')],
            'packages' => SmsService::PACKAGES,
        ]);
    }

    /** Live estimate for the compose form (AJAX). */
    public function estimate(Request $request)
    {
        Gate::authorize('sms.view');
        $data = $this->validatedCampaign($request, false);
        $recipients = $this->sms->recipients($data['opt']);

        return response()->json([
            'recipients' => $recipients->count(),
            'sms' => $this->sms->estimate($data['body'], $recipients),
            'balance' => $this->sms->balance(),
        ]);
    }

    public function send(Request $request)
    {
        Gate::authorize('sms.send');
        $data = $this->validatedCampaign($request, true);
        $n = $this->sms->campaign($data['body'], $data['opt'], $data['template']);
        [$sent, $failed] = $this->sms->process(500);

        return redirect()->route('sms.index')->with('ok', __('Поставлено в очередь: :n, отправлено: :s, ошибок: :f', ['n' => $n, 's' => $sent, 'f' => $failed]));
    }

    protected function validatedCampaign(Request $request, bool $strict): array
    {
        $v = $request->validate([
            'template_id' => 'nullable|integer',
            'body' => 'nullable|string|max:1000',
            'type' => 'required|in:students,guardians,teachers',
            'mode' => 'required|in:all,selected',
            'ids' => 'nullable|array', 'ids.*' => 'integer',
            'group_id' => 'nullable|integer',
            'debtors' => 'nullable|boolean',
        ]);
        $template = ! empty($v['template_id']) ? SmsTemplate::findOrFail($v['template_id']) : null;
        if ($template && $template->status !== 'approved') {
            throw ValidationException::withMessages(['template_id' => 'Шаблон не утверждён.']);
        }
        $body = $template?->body ?? trim((string) ($v['body'] ?? ''));
        if ($strict && $body === '') {
            throw ValidationException::withMessages(['body' => 'Выберите шаблон или введите текст.']);
        }

        return ['template' => $template, 'body' => $body, 'opt' => [
            'type' => $v['type'], 'mode' => $v['mode'], 'ids' => $v['ids'] ?? [],
            'group_id' => $v['group_id'] ?? null, 'debtors' => (bool) ($v['debtors'] ?? false),
        ]];
    }

    public function storeTemplate(Request $request)
    {
        Gate::authorize('sms.templates');
        $v = $request->validate(['name' => 'required|string|max:100', 'body' => 'required|string|max:1000', 'comment' => 'nullable|string|max:255', 'is_shared' => 'nullable|boolean']);
        SmsTemplate::create($v + ['status' => 'approved']);

        return back()->with('ok', __('Сохранено'));
    }

    public function destroyTemplate(string $id)
    {
        Gate::authorize('sms.templates');
        SmsTemplate::findOrFail($id)->delete();

        return back()->with('ok', __('Удалено'));
    }

    public function saveAuto(Request $request)
    {
        Gate::authorize('sms.templates');
        $v = $request->validate(['absence' => 'nullable|integer', 'payment' => 'nullable|integer']);
        foreach (['absence', 'payment'] as $k) {
            $id = $v[$k] ?? null;
            if ($id && ! SmsTemplate::whereKey($id)->exists()) {
                throw ValidationException::withMessages([$k => 'Шаблон не найден.']);
            }
            Setting::put('sms.auto.'.$k, $id ? (string) $id : null);
        }

        return back()->with('ok', __('Сохранено'));
    }

    public function buy(Request $request)
    {
        Gate::authorize('sms.templates');
        $v = $request->validate(['quantity' => 'required|integer|min:1|max:1000000', 'note' => 'nullable|string|max:255', 'receipt' => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:5120']);
        $path = $request->hasFile('receipt') ? Upload::store($request->file('receipt'), 'sms-receipts') : null;
        $this->sms->packageRequest((int) $v['quantity'], $path, $v['note'] ?? null, auth()->id());

        return back()->with('ok', __('Заявка отправлена'));
    }

    /** Platform owner (users.manage + super_admin) confirms a bought package. */
    public function approve(string $id)
    {
        Gate::authorize('settings.manage');
        // top-ups are normally confirmed by the platform operator (php artisan sms:credit); self-approval is opt-in
        abort_unless(config('services.sms.self_approve') && auth()->user()->hasRole('super_admin'), 403);
        $this->sms->approvePackage(SmsPackageRequest::findOrFail($id));

        return back()->with('ok', __('Баланс пополнен'));
    }
}
