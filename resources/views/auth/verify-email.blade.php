@extends('layouts.app')

@section('content')
    <main class="flex min-h-screen items-center justify-center bg-slate-50 px-4 py-12">
        <section class="w-full max-w-md rounded-3xl border border-slate-200 bg-white p-8 text-center shadow-xl sm:p-10">
            <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-amber-100 text-amber-700">
                <i class="fa-solid fa-envelope text-xl"></i>
            </div>

            <h1 class="mt-6 font-serif text-3xl font-bold text-slate-900">Verify your email</h1>
            <p class="mt-3 text-sm leading-6 text-slate-600">
                We sent a verification link to <strong class="text-slate-800">{{ auth()->user()->email }}</strong>.
                Open the link in that email to confirm your account.
            </p>

            @if (session('status'))
                <div class="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                    {{ session('status') }}
                </div>
            @endif

            <form method="POST" action="{{ route('verification.send') }}" class="mt-6">
                @csrf
                <button
                    type="submit"
                    class="w-full rounded-xl bg-amber-600 px-5 py-3 text-sm font-bold text-white transition hover:bg-amber-500"
                >
                    Resend verification email
                </button>
            </form>

            <a wire:navigate href="{{ route('home') }}" class="mt-5 inline-block text-sm font-semibold text-slate-500 hover:text-slate-700">
                Return to the directory
            </a>
        </section>
    </main>
@endsection
