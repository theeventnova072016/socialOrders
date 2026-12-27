<div class="mx-auto max-w-5xl space-y-7">
    <div><p class="text-xs font-semibold uppercase tracking-[0.16em] text-indigo-600">Account</p><h1 class="mt-1 text-3xl font-semibold tracking-tight text-slate-950">Profile & security</h1><p class="mt-2 text-sm text-slate-500">Manage your personal details, sign-in email, and password.</p></div>
    <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center gap-4 border-b border-slate-100 bg-gradient-to-r from-indigo-50/80 via-white to-white px-6 py-6 sm:px-8">
            <span class="grid size-16 place-items-center rounded-2xl bg-gradient-to-br from-indigo-500 to-violet-600 text-xl font-bold text-white shadow-lg shadow-indigo-200">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
            <div class="min-w-0 flex-1"><p class="text-xl font-semibold text-slate-950">{{ auth()->user()->name }}</p><p class="mt-1 truncate text-sm text-slate-500">{{ auth()->user()->email }}</p></div>
            <span class="rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-700">{{ auth()->user()->hasVerifiedEmail() ? 'Email verified' : 'Verification needed' }}</span>
        </div>
        <div class="grid divide-y divide-slate-100 lg:grid-cols-2 lg:divide-x lg:divide-y-0">
            <div class="p-6 sm:p-8"><livewire:profile.update-profile-information-form /></div>
            <div class="p-6 sm:p-8"><livewire:profile.update-password-form /></div>
        </div>
    </section>
    <section class="rounded-3xl border border-rose-200 bg-white p-6 shadow-sm sm:p-8">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"><div><p class="text-xs font-semibold uppercase tracking-[0.14em] text-rose-600">Danger zone</p><h2 class="mt-1 text-lg font-semibold text-slate-900">Delete account</h2><p class="mt-1 max-w-xl text-sm text-slate-500">This permanently deletes your user account and may affect access to its businesses. Confirm carefully before continuing.</p></div><livewire:profile.delete-user-form /></div>
    </section>
</div>
