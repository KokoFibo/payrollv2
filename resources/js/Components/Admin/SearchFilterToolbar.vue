<script setup>
import { computed } from "vue";
import Tooltip from "primevue/tooltip";

const vTooltip = Tooltip;

const props = defineProps({
    modelValue: { type: String, default: "" },
    placeholder: { type: String, default: "Cari data..." },
    filterCount: { type: Number, default: 0 },
    expanded: { type: Boolean, default: false },
    panelId: { type: String, required: true },
    clearTooltip: { type: String, default: "" },
    filterTooltip: { type: String, default: "" },
});

const emit = defineEmits(["update:modelValue", "update:expanded", "search"]);

const filterLabel = computed(() => (
    props.filterCount > 0 ? `Filter (${props.filterCount})` : "Filter"
));

function updateSearch(value) {
    emit("update:modelValue", value);
    emit("search");
}

function clearSearch() {
    updateSearch("");
}

function toggleFilters() {
    emit("update:expanded", !props.expanded);
}
</script>

<template>
    <div class="rounded-2xl border border-slate-200/80 bg-slate-50/70 p-3 dark:border-slate-800 dark:bg-slate-950/30 sm:p-4">
        <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
            <div class="relative min-w-0 flex-1">
                <i
                    class="pi pi-search pointer-events-none absolute left-3.5 top-1/2 z-10 -translate-y-1/2 text-sm text-slate-400"
                    aria-hidden="true"
                />
                <InputText
                    :model-value="modelValue"
                    :placeholder="placeholder"
                    class="h-11 w-full pl-10 pr-10"
                    type="text"
                    inputmode="search"
                    @update:model-value="updateSearch"
                />
                <Button
                    v-if="modelValue"
                    v-tooltip.bottom="clearTooltip"
                    icon="pi pi-times"
                    text
                    rounded
                    severity="secondary"
                    class="absolute right-1 top-1/2 -translate-y-1/2"
                    aria-label="Hapus pencarian"
                    @click="clearSearch"
                />
            </div>

            <Button
                v-tooltip.bottom="filterTooltip"
                :label="filterLabel"
                :icon="expanded ? 'pi pi-chevron-up' : 'pi pi-sliders-h'"
                severity="secondary"
                outlined
                class="h-11 w-full justify-center sm:w-auto sm:min-w-36"
                :aria-expanded="expanded"
                :aria-controls="panelId"
                @click="toggleFilters"
            />
        </div>

        <Transition
            enter-active-class="transition duration-150 ease-out"
            enter-from-class="-translate-y-1 opacity-0"
            enter-to-class="translate-y-0 opacity-100"
            leave-active-class="transition duration-100 ease-in"
            leave-from-class="translate-y-0 opacity-100"
            leave-to-class="-translate-y-1 opacity-0"
        >
            <div
                v-if="expanded"
                :id="panelId"
                class="mt-3 border-t border-slate-200/80 pt-3 dark:border-slate-800"
            >
                <slot />
            </div>
        </Transition>
    </div>
</template>
