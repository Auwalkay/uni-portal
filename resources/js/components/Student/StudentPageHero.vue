<script setup lang="ts">
withDefaults(defineProps<{
    title: string;
    subtitle?: string;
    badge?: string;
    gradientClass?: string;
    compact?: boolean;
}>(), {
    subtitle: '',
    badge: '',
    gradientClass: 'from-emerald-600 via-teal-600 to-emerald-800',
    compact: false,
});
</script>

<template>
    <div
        class="relative overflow-hidden shadow-xl border-b border-white/10 bg-gradient-to-br"
        :class="[
            gradientClass,
            compact ? 'rounded-2xl sm:rounded-3xl p-5 sm:p-7 md:p-8 text-white' : 'pt-14 pb-24 px-6 md:px-10 md:rounded-b-[2rem]'
        ]"
    >
        <div class="absolute inset-0 bg-[url('https://grainy-gradients.vercel.app/noise.svg')] opacity-20 brightness-100 mix-blend-overlay pointer-events-none"></div>
        <div class="absolute inset-0 bg-grid-white/5 [mask-image:linear-gradient(0deg,transparent,rgba(255,255,255,0.5))] pointer-events-none"></div>
        <div class="absolute -right-20 -top-20 w-96 h-96 bg-emerald-500/20 rounded-full blur-3xl pointer-events-none"></div>

        <div class="relative max-w-7xl mx-auto flex flex-col md:flex-row justify-between items-start md:items-end gap-6 z-10 text-white">
            <div class="space-y-2">
                <div v-if="badge || $slots.meta" class="flex items-center gap-2">
                    <span v-if="badge" class="inline-flex items-center px-3 py-1 rounded-full text-xs font-medium bg-white/15 backdrop-blur-sm border border-white/20 text-white">
                        {{ badge }}
                    </span>
                    <slot name="meta" />
                </div>
                <h1 class="text-3xl md:text-4xl font-bold tracking-tight text-white font-display">
                    {{ title }}
                </h1>
                <p v-if="subtitle" class="text-emerald-100/85 text-sm md:text-base max-w-2xl font-light leading-relaxed">
                    {{ subtitle }}
                </p>
            </div>
            <div v-if="$slots.actions" class="flex items-center gap-3 self-start md:self-end">
                <slot name="actions" />
            </div>
        </div>
    </div>
</template>
