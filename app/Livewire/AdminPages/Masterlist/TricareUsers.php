<?php

namespace App\Livewire\AdminPages\Masterlist;

use App\Livewire\Concerns\AuthorizesModules;
use App\Livewire\Concerns\HasTabSkeleton;
use App\Mail\PasswordResetConfirmation;
use App\Models\Branch;
use App\Models\Role;
use App\Models\TricareUser;
use App\Support\Modules;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Component;
use Livewire\WithPagination;

class TricareUsers extends Component
{
    use HasTabSkeleton;
    use AuthorizesModules;
    use WithPagination;

    protected $paginationTheme = 'tailwind';

    // =====================================================
    // Table state
    // =====================================================

    public string $search = '';

    // =====================================================
    // Modal visibility flags
    // =====================================================

    public bool $isViewModalOpen = false;

    public bool $isAddModalOpen = false;

    public bool $isEditModalOpen = false;

    // =====================================================
    // Active record
    // =====================================================

    public ?int $selectedUserId = null;

    // =====================================================
    // Add / Edit form fields
    // =====================================================

    public string $firstname = '';

    public string $middlename = '';

    public string $lastname = '';

    public string $username = '';

    public string $email = '';

    public string $password = '';

    public string $contactno = '';

    public string $gender = '';

    public string $civilstatus = '';

    public string $birthdate = '';

    public string $address = '';

    public string $occupation = '';

    public string $beneficiary = '';

    public string $RoleID = '12';

    public string $BranchID = '';

    /*
    |----------------------------------------------------------------------
    | Permissions — global module system (Masterlist - Admin Users)
    |----------------------------------------------------------------------
    */

    protected function module(): int
    {
        return Modules::ADMIN_USERS;
    }

    /**
     * Find one TRICARE user.
     */
    private function findScopedUser($id): ?TricareUser
    {
        return TricareUser::where('UserID', $id)->first();
    }

    public function getSelectedUserProperty(): ?TricareUser
    {
        return $this->selectedUserId
            ? $this->findScopedUser($this->selectedUserId)
            : null;
    }

    /*
    |----------------------------------------------------------------------
    | Search / Table
    |----------------------------------------------------------------------
    */

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function resetTable(): void
    {
        $this->search = '';
        $this->resetPage();
    }

    /*
    |----------------------------------------------------------------------
    | View User
    |----------------------------------------------------------------------
    */

    public function viewUser(int $userId): void
    {
        $user = $this->findScopedUser($userId);

        if (! $user) {
            session()->flash('error', 'User not found.');

            return;
        }

        $this->selectedUserId = $user->UserID;
        $this->isViewModalOpen = true;
    }

    /*
    |----------------------------------------------------------------------
    | Add / Edit User
    |----------------------------------------------------------------------
    */

    private function resetUserForm(): void
    {
        $this->reset([
            'firstname',
            'middlename',
            'lastname',
            'email',
            'username',
            'password',
            'contactno',
            'gender',
            'civilstatus',
            'birthdate',
            'address',
            'occupation',
            'beneficiary',
            'BranchID',
            'RoleID',
            'selectedUserId',
        ]);

        $this->RoleID = '12';
    }

    public function openAddModal(): void
    {
        if (! $this->canCreate) {
            session()->flash('error', 'You do not have permission to add users.');

            return;
        }

        $this->resetUserForm();

        $this->isAddModalOpen = true;
    }

    public function storeUser(): void
    {
        if (! $this->canCreate) {
            session()->flash('error', 'You do not have permission to add users.');

            return;
        }

        $this->validate([
            'firstname' => 'required|string|max:100',
            'middlename' => 'nullable|string|max:100',
            'lastname' => 'required|string|max:100',
            'email' => 'nullable|email|max:255|unique:tricare_users,email',
            'username' => 'required|string|max:50|unique:tricare_users,username',
            'password' => 'required|string|min:6|max:255',
            'contactno' => 'nullable|string|max:20',
            'gender' => 'nullable|in:Male,Female,Other',
            'civilstatus' => 'nullable|string|max:20',
            'birthdate' => 'nullable|date',
            'address' => 'nullable|string',
            'occupation' => 'nullable|string|max:255',
            'beneficiary' => 'nullable|string|max:255',
            'BranchID' => 'nullable|exists:branches,BranchID',
            'RoleID' => 'required|exists:roles,RoleID',
        ]);

        TricareUser::create([
            'BranchID' => $this->BranchID !== '' ? $this->BranchID : null,
            'username' => $this->username,
            'password' => $this->password,
            'lastname' => $this->lastname,
            'firstname' => $this->firstname,
            'middlename' => $this->middlename !== '' ? $this->middlename : null,
            'gender' => $this->gender !== '' ? $this->gender : null,
            'civilstatus' => $this->civilstatus !== '' ? $this->civilstatus : null,
            'birthdate' => $this->birthdate !== '' ? $this->birthdate : null,
            'contactno' => $this->contactno !== '' ? $this->contactno : null,
            'address' => $this->address !== '' ? $this->address : null,
            'occupation' => $this->occupation !== '' ? $this->occupation : null,
            'beneficiary' => $this->beneficiary !== '' ? $this->beneficiary : null,
            'email' => $this->email !== '' ? $this->email : null,
            'RoleID' => $this->RoleID,
        ]);

        session()->flash('success', 'TRICARE user successfully created!');

        $this->resetUserForm();

        $this->isAddModalOpen = false;
    }

    public function editUser(int $userId): void
    {
        if (! $this->canUpdate) {
            session()->flash('error', 'You do not have permission to edit users.');

            return;
        }

        $user = $this->findScopedUser($userId);

        if (! $user) {
            session()->flash('error', 'User not found.');

            return;
        }

        $this->selectedUserId = $user->UserID;
        $this->firstname = $user->firstname ?? '';
        $this->middlename = $user->middlename ?? '';
        $this->lastname = $user->lastname ?? '';
        $this->username = $user->username ?? '';
        $this->email = $user->email ?? '';
        $this->password = '';
        $this->contactno = $user->contactno ?? '';
        $this->gender = $user->gender ?? '';
        $this->civilstatus = $user->civilstatus ?? '';
        $this->birthdate = $user->birthdate
            ? Carbon::parse($user->birthdate)->format('Y-m-d')
            : '';
        $this->address = $user->address ?? '';
        $this->occupation = $user->occupation ?? '';
        $this->beneficiary = $user->beneficiary ?? '';
        $this->BranchID = $user->BranchID !== null ? (string) $user->BranchID : '';
        $this->RoleID = (string) ($user->RoleID ?? '12');

        $this->isEditModalOpen = true;
    }

    public function updateUser(): void
    {
        if (! $this->canUpdate) {
            session()->flash('error', 'You do not have permission to edit users.');

            return;
        }

        $this->validate([
            'firstname' => 'required|string|max:100',
            'middlename' => 'nullable|string|max:100',
            'lastname' => 'required|string|max:100',
            'email' => [
                'nullable',
                'email',
                'max:255',
                Rule::unique('tricare_users', 'email')->ignore($this->selectedUserId, 'UserID'),
            ],
            'username' => [
                'required',
                'string',
                'max:50',
                Rule::unique('tricare_users', 'username')->ignore($this->selectedUserId, 'UserID'),
            ],
            'contactno' => 'nullable|string|max:20',
            'gender' => 'nullable|in:Male,Female,Other',
            'civilstatus' => 'nullable|string|max:20',
            'birthdate' => 'nullable|date',
            'address' => 'nullable|string',
            'occupation' => 'nullable|string|max:255',
            'beneficiary' => 'nullable|string|max:255',
            'BranchID' => 'nullable|exists:branches,BranchID',
            'RoleID' => 'required|exists:roles,RoleID',
        ]);

        $user = $this->findScopedUser($this->selectedUserId);

        if (! $user) {
            $this->isEditModalOpen = false;

            return;
        }

        $user->update([
            'BranchID' => $this->BranchID !== '' ? $this->BranchID : null,
            'username' => $this->username,
            'lastname' => $this->lastname,
            'firstname' => $this->firstname,
            'middlename' => $this->middlename !== '' ? $this->middlename : null,
            'gender' => $this->gender !== '' ? $this->gender : null,
            'civilstatus' => $this->civilstatus !== '' ? $this->civilstatus : null,
            'birthdate' => $this->birthdate !== '' ? $this->birthdate : null,
            'contactno' => $this->contactno !== '' ? $this->contactno : null,
            'address' => $this->address !== '' ? $this->address : null,
            'occupation' => $this->occupation !== '' ? $this->occupation : null,
            'beneficiary' => $this->beneficiary !== '' ? $this->beneficiary : null,
            'email' => $this->email !== '' ? $this->email : null,
            'RoleID' => $this->RoleID,
        ]);

        $this->isEditModalOpen = false;

        session()->flash('success', 'User updated successfully.');
    }

    public function closeModal(): void
    {
        $this->resetUserForm();

        $this->isAddModalOpen = false;
        $this->isEditModalOpen = false;
    }

    /*
    |----------------------------------------------------------------------
    | Set New Password (same flow as Admin Users)
    |----------------------------------------------------------------------
    */

    private function passwordPolicy(): array
    {
        $applied = Password::default()->appliedRules();

        return [
            'min' => (int) $applied['min'],
            'mixedCase' => (bool) $applied['mixedCase'],
            'letters' => (bool) $applied['letters'],
            'numbers' => (bool) $applied['numbers'],
            'symbols' => (bool) $applied['symbols'],
            'uncompromised' => (bool) $applied['uncompromised'],
        ];
    }

    private function passwordPolicyHint(array $policy): string
    {
        $parts = ['at least '.$policy['min'].' characters'];

        if ($policy['mixedCase']) {
            $parts[] = 'uppercase and lowercase letters';
        } elseif ($policy['letters']) {
            $parts[] = 'letters';
        }

        if ($policy['numbers']) {
            $parts[] = 'numbers';
        }

        if ($policy['symbols']) {
            $parts[] = 'symbols';
        }

        return 'Must contain '.implode(', ', $parts).'.';
    }

    public function promptUserPasswordReset($id): void
    {
        if (! $this->canUpdate) {
            $this->dispatch(
                'user-password-error',
                message: 'You do not have permission to reset user passwords.'
            );

            return;
        }

        $user = $this->findScopedUser($id);

        if (! $user) {
            $this->dispatch(
                'user-password-error',
                message: 'User not found.'
            );

            return;
        }

        $policy = $this->passwordPolicy();

        $this->dispatch(
            'set-user-password',
            id: $user->UserID,
            name: trim(
                ($user->firstname ?? '').' '.($user->lastname ?? '')
            ),
            policy: $policy,
            hint: $this->passwordPolicyHint($policy),
        );
    }

    /**
     * Persist the new password (called from the SweetAlert confirm dialog).
     */
    public function resetUserPassword($id, $password): void
    {
        if (! $this->canUpdate) {
            $this->dispatch(
                'user-password-error',
                message: 'You do not have permission to reset user passwords.'
            );

            return;
        }

        $user = $this->findScopedUser($id);

        if (! $user) {
            $this->dispatch(
                'user-password-error',
                message: 'User not found.'
            );

            return;
        }

        $password = (string) $password;

        $validator = Validator::make(
            ['password' => $password],
            ['password' => ['required', 'string', Password::default()]]
        );

        if ($validator->fails()) {
            $this->dispatch(
                'user-password-error',
                message: $validator->errors()->first('password')
            );

            return;
        }

        try {
            $user->update([
                'password' => $password,
            ]);

            Log::info('Admin reset TRICARE user password', [
                'user_id' => $user->UserID,
                'reset_by' => Auth::id(),
            ]);

            $emailQueued = false;

            if (filled($user->email)) {
                try {
                    Mail::to($user->email)->queue(
                        new PasswordResetConfirmation($user, $password)
                    );

                    $emailQueued = true;
                } catch (\Throwable $e) {
                    Log::error('Failed to queue TRICARE password reset email', [
                        'user_id' => $user->UserID,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            $name = trim(
                ($user->firstname ?? '').' '.($user->lastname ?? '')
            );

            $text = $emailQueued
                ? "{$name}'s password has been changed successfully. "
                    ."A password confirmation email has been queued for {$user->email}."
                : "{$name}'s password has been changed successfully. "
                    .'However, the confirmation email could not be queued. Please notify the user securely.';

            $this->dispatch('swal:success', [
                'title' => 'Password Updated!',
                'text' => $text,
            ]);
        } catch (\Throwable $e) {
            Log::error('TRICARE user password reset failed', [
                'user_id' => $user->UserID,
                'error' => $e->getMessage(),
            ]);

            $this->dispatch(
                'user-password-error',
                message: 'Something went wrong while updating the password.'
            );
        }
    }

    /*
    |----------------------------------------------------------------------
    | Render
    |----------------------------------------------------------------------
    */

    public function render()
    {
        $users = TricareUser::query()
            ->with(['branch', 'role'])
            ->when(
                filled($this->search),
                function ($query) {
                    $search = trim($this->search);

                    $query->where(function ($q) use ($search) {
                        $q->where('firstname', 'like', "%{$search}%")
                            ->orWhere('middlename', 'like', "%{$search}%")
                            ->orWhere('lastname', 'like', "%{$search}%")
                            ->orWhere('username', 'like', "%{$search}%")
                            ->orWhere('contactno', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
                }
            )
            ->latest('UserID')
            ->paginate(10);

        return view(
            'livewire.admin-pages.masterlist.tricare-users',
            [
                'users' => $users,
                'branches' => Branch::orderBy('branchName')->get(),
                'roles' => Role::orderBy('RoleID')->get(),
            ]
        );
    }
}
