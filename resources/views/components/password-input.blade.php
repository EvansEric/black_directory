<div x-data="{ visible: false }" class="relative">
    <input
        x-bind:type="visible ? 'text' : 'password'"
        {{ $attributes->class(['w-full pr-11']) }}
    >
    <button
        type="button"
        x-on:click="visible = ! visible"
        x-bind:aria-label="visible ? 'Hide password' : 'Show password'"
        x-bind:title="visible ? 'Hide password' : 'Show password'"
        class="absolute inset-y-0 right-0 flex items-center px-3.5 text-slate-400 transition hover:text-slate-700 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-amber-500"
        data-password-toggle
    >
        <i x-show="! visible" class="fa-solid fa-eye" aria-hidden="true"></i>
        <i x-show="visible" x-cloak class="fa-solid fa-eye-slash" aria-hidden="true"></i>
    </button>
</div>
