<?php

namespace App\Http\Controllers\Web;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserRequest;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class UserController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index()
    {
        Gate::authorize('manage-users');

        return view('users.index', ['users' => User::orderBy('name')->paginate(15)]);
    }

    public function create()
    {
        Gate::authorize('manage-users');

        return view('users.form', ['user' => new User]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $user = new User(collect($data)->only(['name', 'email', 'password', 'company', 'phone'])->all());
        $user->role = UserRole::from($data['role']); // role is set explicitly - not mass assignable
        $user->save();

        $this->audit->log('user.created', $user, $request->user(), null, ['email' => $user->email, 'role' => $user->role->value]);

        return redirect()->route('users.index')->with('status', __('Pengguna dibuat.'));
    }

    public function edit(User $user)
    {
        Gate::authorize('manage-users');

        return view('users.form', ['user' => $user]);
    }

    public function update(StoreUserRequest $request, User $user): RedirectResponse
    {
        $data = $request->validated();
        $old = ['name' => $user->name, 'email' => $user->email, 'role' => $user->role->value];

        if ($user->is($request->user()) && $data['role'] !== $user->role->value) {
            return back()->withErrors(['role' => __('Anda tidak bisa mengubah peran Anda sendiri.')])->withInput();
        }

        $user->fill(collect($data)->only(['name', 'email', 'company', 'phone'])->all());
        $user->role = UserRole::from($data['role']);
        if (filled($data['password'] ?? null)) {
            $user->password = $data['password'];
        }
        $user->save();

        $this->audit->log('user.updated', $user, $request->user(), $old, ['name' => $user->name, 'email' => $user->email, 'role' => $user->role->value]);

        return redirect()->route('users.index')->with('status', __('Pengguna diperbarui.'));
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('manage-users');

        if ($user->is($request->user())) {
            return back()->withErrors(['delete' => __('Anda tidak bisa menghapus akun Anda sendiri.')]);
        }
        if ($user->shipments()->exists()) {
            return back()->withErrors(['delete' => __('Pengguna ini memiliki pengiriman sehingga tidak bisa dihapus.')]);
        }

        $this->audit->log('user.deleted', $user, $request->user(), ['email' => $user->email, 'role' => $user->role->value], null);
        $user->delete();

        return redirect()->route('users.index')->with('status', __('Pengguna dihapus.'));
    }
}
