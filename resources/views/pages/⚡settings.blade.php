<?php

use App\Services\AccountDeletionService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new
#[Layout('layouts.app')]
#[Title('Account Settings | Noir Directory')]
class extends Component
{
    use WithFileUploads;

    public $avatarUpload;

    public function mount(): void
    {
        abort_unless(Auth::check(), 403);
    }

    public function updatedAvatarUpload(): void
    {
        $user = Auth::user();
        abort_unless($user, 403);

        $this->validate([
            'avatarUpload' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $path = $this->avatarUpload->store('avatars', 'public');
        $previousAvatar = $user->avatar;

        $user->forceFill(['avatar' => $path])->save();

        if ($previousAvatar && ! str_starts_with($previousAvatar, 'http')) {
            Storage::disk('public')->delete($previousAvatar);
        }

        $this->reset('avatarUpload');
        $this->dispatch('avatar-updated');
        session()->flash('status', 'Your avatar has been updated.');
    }

    public function removeAvatar(): void
    {
        $user = Auth::user();
        abort_unless($user, 403);

        if ($user->avatar && ! str_starts_with($user->avatar, 'http')) {
            Storage::disk('public')->delete($user->avatar);
        }

        $user->forceFill(['avatar' => null])->save();
        $this->dispatch('avatar-updated');
        session()->flash('status', 'Your avatar has been removed.');
    }

    public function deleteAccount(AccountDeletionService $accounts): void
    {
        $user = Auth::user();
        abort_unless($user, 403);

        $accounts->delete($user);

        Auth::forgetGuards();
        Session::invalidate();
        Session::regenerateToken();

        $this->redirect('/', navigate: true);
    }
};
?>

<div class="flex min-h-screen flex-col bg-slate-50">
    <livewire:navigation />

    @if (session('status'))
        <x-toastr-message :message="session('status')" />
    @endif

    <main class="mx-auto w-full max-w-4xl grow px-4 py-10 sm:px-6 sm:py-14 lg:px-8">
        <div class="mb-8">
            <p class="text-xs font-bold uppercase tracking-wider text-amber-700">User dashboard</p>
            <h1 class="mt-2 font-serif text-3xl font-bold text-slate-900">Account settings</h1>
            <p class="mt-2 text-sm text-slate-600">Manage your profile image and account.</p>
        </div>

        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" data-avatar-control>
            <div class="flex flex-col gap-6 sm:flex-row sm:items-center">
                <div class="flex h-24 w-24 shrink-0 items-center justify-center overflow-hidden rounded-full bg-amber-500 text-3xl font-bold text-slate-900">
                    @if (auth()->user()->avatar)
                        <img src="{{ asset('storage/'.auth()->user()->avatar) }}" alt="{{ auth()->user()->name }} avatar" class="h-full w-full object-cover">
                    @else
                        {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                    @endif
                </div>

                <div class="min-w-0 grow">
                    <h2 class="text-lg font-bold text-slate-900">Profile avatar</h2>
                    <p class="mt-1 text-sm text-slate-500">Upload a JPG, PNG, or WebP image up to 2 MB.</p>
                    <div class="mt-4 flex flex-wrap items-center gap-3">
                        <label for="avatar-upload-{{ auth()->id() }}" class="cursor-pointer rounded-xl bg-amber-600 px-4 py-2.5 text-sm font-bold text-white transition hover:bg-amber-500">
                            <i class="fa-solid fa-camera mr-2"></i>{{ auth()->user()->avatar ? 'Change avatar' : 'Add avatar' }}
                        </label>
                        <input
                            id="avatar-upload-{{ auth()->id() }}"
                            wire:model.live="avatarUpload"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            class="sr-only"
                            aria-label="Upload profile avatar"
                        >
                        @if (auth()->user()->avatar)
                            <button
                                type="button"
                                wire:click="removeAvatar"
                                data-toastr-confirm="Remove your profile avatar?"
                                data-toastr-type="warning"
                                data-toastr-confirm-label="Remove avatar"
                                class="rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-bold text-slate-700 transition hover:border-red-300 hover:bg-red-50 hover:text-red-700"
                            >
                                Remove avatar
                            </button>
                        @endif
                    </div>
                    @error('avatarUpload')
                        <p class="mt-2 text-sm font-semibold text-red-600">{{ $message }}</p>
                    @enderror
                    <p wire:loading wire:target="avatarUpload" class="mt-2 text-sm text-slate-500">Uploading...</p>
                </div>
            </div>
        </section>

        <section class="mt-8 rounded-2xl border border-red-200 bg-white p-6 shadow-sm">
            <p class="text-xs font-bold uppercase tracking-wider text-red-600">Danger zone</p>
            <h2 class="mt-2 text-lg font-bold text-slate-900">Delete account</h2>
            <p class="mt-2 max-w-2xl text-sm text-slate-600">
                Permanently delete your account, business listings, and associated content. Active subscriptions will be canceled. This action cannot be undone.
            </p>
            <button
                type="button"
                wire:click="deleteAccount"
                data-toastr-confirm="Delete your account, businesses, and associated content? This cannot be undone."
                data-toastr-type="danger"
                data-toastr-confirm-label="Delete my account"
                class="mt-5 rounded-xl bg-red-600 px-5 py-3 text-sm font-bold text-white transition hover:bg-red-500"
            >
                <i class="fa-solid fa-trash mr-2"></i> Delete Account
            </button>
        </section>
    </main>

    <x-footer />
</div>
