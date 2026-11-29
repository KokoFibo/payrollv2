<script setup>
import { computed, ref } from "vue";

const props = defineProps({
    modelValue: { type: Array, default: () => [] },
    placeholder: { type: String, default: "Cari dan pilih beberapa karyawan" },
});

const emit = defineEmits(["update:modelValue"]);
const suggestions = ref([]);
const loading = ref(false);

const value = computed({
    get: () => props.modelValue,
    set: (employees) => emit("update:modelValue", employees),
});

async function search(event) {
    const query = String(event.query ?? "").trim();

    if (query === "") {
        suggestions.value = [];

        return;
    }

    loading.value = true;

    try {
        const response = await fetch(
            `${route("admin.employees.options")}?search=${encodeURIComponent(query)}`,
            {
                headers: {
                    Accept: "application/json",
                    "X-Requested-With": "XMLHttpRequest",
                },
                credentials: "same-origin",
            },
        );
        suggestions.value = response.ok ? await response.json() : [];
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <AutoComplete
        v-model="value"
        :suggestions="suggestions"
        option-label="label"
        :placeholder="placeholder"
        :loading="loading"
        multiple
        force-selection
        class="w-full"
        input-class="w-full"
        @complete="search"
    />
</template>
