<?php

namespace App\Http\Controllers;

use App\Models\EmailList;
use App\Models\Plan;
use App\Models\User;
use App\Models\VerificationJob;
use App\Models\VerificationLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function index(): View
    {
        return view('admin.index', [
            'users' => User::query()->latest()->paginate(30, ['*'], 'users_page'),
            'lists' => EmailList::query()->with('user:id,name,email')->latest()->limit(30)->get(),
            'plans' => Plan::query()->withCount('subscriptions')->orderBy('price_cents')->get(),
            'failedJobs' => VerificationJob::query()->with('emailList:id,user_id,name')->where('status', 'failed')->latest()->limit(30)->get(),
            'apiUsage' => \App\Models\ApiUsageLog::query()->with(['user:id,email', 'apiKey:id,name'])->latest()->limit(30)->get(),
            'verificationLogs' => VerificationLog::query()->with(['user:id,email', 'verification:id,email'])->latest()->limit(30)->get(),
        ]);
    }

    public function adjustCredits(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'between:-100000,100000', 'not_in:0'],
            'reason' => ['required', 'string', 'max:160'],
        ]);

        DB::transaction(function () use ($request, $user, $data): void {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            $balance = $lockedUser->credits + (int) $data['amount'];
            if ($balance < 0) {
                abort(422, 'Credit balance cannot become negative.');
            }

            $lockedUser->credits = $balance;
            $lockedUser->save();
            $lockedUser->creditTransactions()->create([
                'admin_user_id' => $request->user()->id,
                'idempotency_key' => 'admin:'.Str::uuid(),
                'amount' => (int) $data['amount'],
                'balance_after' => $balance,
                'reason' => $data['reason'],
            ]);
        });

        return back()->with('status', 'Credit balance adjusted.');
    }

    public function storePlan(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'slug' => ['required', 'alpha_dash', 'max:80', 'unique:plans,slug'],
            'monthly_credits' => ['required', 'integer', 'min:1'],
            'price_cents' => ['required', 'integer', 'min:0'],
            'currency' => ['required', 'string', 'size:3'],
        ]);

        Plan::query()->create($data + ['is_active' => true]);

        return back()->with('status', 'Plan created.');
    }

    public function updatePlan(Request $request, Plan $plan): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'monthly_credits' => ['required', 'integer', 'min:1'],
            'price_cents' => ['required', 'integer', 'min:0'],
            'currency' => ['required', 'string', 'size:3'],
            'is_active' => ['required', Rule::in(['0', '1'])],
        ]);
        $data['is_active'] = $data['is_active'] === '1';
        $plan->update($data);

        return back()->with('status', 'Plan updated.');
    }
}