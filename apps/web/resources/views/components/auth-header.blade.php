@props([
    'title',
    'description',
])

<div class="flex w-full flex-col gap-2 text-center lg:text-start">
    <h1 class="text-3xl font-semibold tracking-tight text-balance text-zinc-900 sm:text-[2.125rem] dark:text-white">{{ $title }}</h1>
    <p class="text-[15px] text-zinc-500 dark:text-zinc-400">{{ $description }}</p>
</div>
