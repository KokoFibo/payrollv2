<script setup>
import { computed, ref, watch } from "vue";
import { useForm } from "@inertiajs/vue3";
import { useConfirm } from "primevue/useconfirm";

const props = defineProps({
    active: { type: Boolean, default: false },
    result: { type: Object, default: null },
});

const confirm = useConfirm();
const preview = ref(null);
const storage = ref(null);
const loading = ref(false);
const storageLoading = ref(false);
const error = ref("");
const storageError = ref("");
const form = useForm({});
let loaded = false;

const rehireReferenceCount = computed(() => Number(
    preview.value?.rehire_reference_count ?? 0,
));
const unresolvedAmbiguousReferenceCount = computed(() => Number(
    preview.value?.unresolved_ambiguous_reference_count ?? 0,
));
const canRepair = computed(() => (
    preview.value
    && preview.value.candidate_files > 0
    && Number(preview.value.conflict_count) === 0
));

async function loadPreview(force = false) {
    if (loading.value || (loaded && !force)) {
        return;
    }

    loading.value = true;
    error.value = "";

    try {
        const response = await fetch(
            route("admin.developer-settings.employee-files.preview"),
            {
                credentials: "same-origin",
                headers: { Accept: "application/json" },
            },
        );
        const payload = await response.json();

        if (!response.ok) {
            throw new Error(payload.message || "Preview dokumen gagal dimuat.");
        }

        preview.value = payload;
        loaded = true;
    } catch (requestError) {
        error.value = requestError.message;
    } finally {
        loading.value = false;
    }
}

async function checkStorage() {
    storageLoading.value = true;
    storageError.value = "";

    try {
        const response = await fetch(
            route("admin.developer-settings.employee-files.storage"),
            {
                credentials: "same-origin",
                headers: { Accept: "application/json" },
            },
        );
        const payload = await response.json();

        if (!response.ok) {
            throw new Error(payload.message || "Bucket S3 gagal diperiksa.");
        }

        storage.value = payload;
    } catch (requestError) {
        storageError.value = requestError.message;
    } finally {
        storageLoading.value = false;
    }
}

function startRepair() {
    if (!canRepair.value || form.processing) {
        return;
    }

    confirm.require({
        message: `${Number(preview.value.candidate_files).toLocaleString("id-ID")} dokumen akan dihubungkan ulang. ${Number(preview.value.rehire_reference_count ?? 0).toLocaleString("id-ID")} ID rehire akan diarahkan ke karyawan aktif, sedangkan ${Number(preview.value.unresolved_ambiguous_reference_files ?? 0).toLocaleString("id-ID")} dokumen dengan ID ambigu akan dilewati.`,
        header: "Perbaiki mapping dokumen karyawan?",
        icon: "pi pi-wrench",
        rejectLabel: "Batal",
        acceptLabel: "Perbaiki Mapping",
        rejectClass: "p-button-secondary p-button-outlined",
        acceptClass: "p-button-danger",
        accept: () => {
            form.post(route("admin.developer-settings.employee-files.repair"), {
                preserveScroll: true,
                onSuccess: () => {
                    loaded = false;
                    loadPreview(true);
                },
            });
        },
    });
}

watch(
    () => props.active,
    (active) => {
        if (active) {
            loadPreview();
        }
    },
    { immediate: true },
);
</script>

<template>
    <Card class="border border-slate-200/80 bg-white dark:border-slate-800 dark:bg-slate-900">
        <template #title>
            <div class="flex flex-col gap-4 px-1 lg:flex-row lg:items-start lg:justify-between">
                <div>
                    <h2 class="text-base font-bold text-slate-950 dark:text-white">Perbaiki Mapping Dokumen Karyawan</h2>
                    <p class="mt-1 max-w-3xl text-xs font-normal leading-5 text-slate-500 dark:text-slate-400">
                        Menghubungkan ulang <span class="font-mono">employee_files.karyawan_id</span>
                        berdasarkan folder <span class="font-mono">id_file_karyawan</span> pada path dokumen.
                        Cocok digunakan setelah menyalin tabel dokumen antar-database.
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button
                        label="Preview Mapping"
                        icon="pi pi-refresh"
                        severity="secondary"
                        outlined
                        :loading="loading"
                        @click="loadPreview(true)"
                    />
                    <Button
                        label="Perbaiki Mapping"
                        icon="pi pi-wrench"
                        severity="danger"
                        :loading="form.processing"
                        :disabled="!canRepair"
                        @click="startRepair"
                    />
                </div>
            </div>
        </template>

        <template #content>
            <Message v-if="form.errors.employee_file_repair" severity="error" :closable="false" class="mb-4">
                {{ form.errors.employee_file_repair }}
            </Message>
            <Message v-if="error" severity="error" :closable="false" class="mb-4">{{ error }}</Message>
            <ProgressBar v-if="loading" mode="indeterminate" class="mb-4" />

            <div v-if="preview" class="space-y-5">
                <div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
                    <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                        <p class="text-xs text-slate-400">Total dokumen</p>
                        <p class="mt-1 text-xl font-bold">{{ Number(preview.total_files).toLocaleString("id-ID") }}</p>
                    </div>
                    <div class="rounded-xl border border-emerald-200 p-3 dark:border-emerald-900/50">
                        <p class="text-xs text-emerald-600 dark:text-emerald-300">Sudah terhubung</p>
                        <p class="mt-1 text-xl font-bold text-emerald-700 dark:text-emerald-300">{{ Number(preview.connected_files).toLocaleString("id-ID") }}</p>
                    </div>
                    <div class="rounded-xl border border-red-200 p-3 dark:border-red-900/50">
                        <p class="text-xs text-red-600 dark:text-red-300">Orphan</p>
                        <p class="mt-1 text-xl font-bold text-red-700 dark:text-red-300">{{ Number(preview.orphan_files).toLocaleString("id-ID") }}</p>
                    </div>
                    <div class="rounded-xl border border-sky-200 p-3 dark:border-sky-500/30">
                        <p class="text-xs text-sky-600 dark:text-sky-300">Bisa diperbaiki</p>
                        <p class="mt-1 text-xl font-bold text-sky-700 dark:text-sky-300">{{ Number(preview.candidate_files).toLocaleString("id-ID") }}</p>
                    </div>
                    <div class="rounded-xl border border-amber-200 p-3 dark:border-amber-900/50">
                        <p class="text-xs text-amber-600 dark:text-amber-300">Path tidak cocok</p>
                        <p class="mt-1 text-xl font-bold text-amber-700 dark:text-amber-300">{{ Number(preview.unmatched_reference_files).toLocaleString("id-ID") }}</p>
                    </div>
                    <div class="rounded-xl border border-violet-200 p-3 dark:border-violet-500/30">
                        <p class="text-xs text-violet-600 dark:text-violet-300">Konflik</p>
                        <p class="mt-1 text-xl font-bold text-violet-700 dark:text-violet-300">{{ Number(preview.conflict_count).toLocaleString("id-ID") }}</p>
                    </div>
                </div>

                <div class="rounded-xl border border-sky-200 bg-sky-50/60 px-4 py-3 text-xs leading-5 text-sky-900 dark:border-sky-500/30 dark:bg-sky-500/10 dark:text-sky-100">
                    ID dengan satu karyawan aktif dan sisanya resigned dianggap rehire dan diarahkan ke karyawan aktif.
                    ID duplikat lain, path yang tidak cocok, dan konflik <span class="font-mono">source_file_id</span>
                    akan dilewati tanpa perubahan.
                </div>

                <Message
                    v-if="rehireReferenceCount > 0"
                    severity="info"
                    :closable="false"
                    class="mt-4"
                >
                    <div class="space-y-1 text-sm">
                        <p class="font-bold">
                            {{ Number(rehireReferenceCount).toLocaleString("id-ID") }}
                            ID terdeteksi sebagai rehire.
                        </p>
                        <p>
                            {{ Number(preview.rehire_reference_files ?? 0).toLocaleString("id-ID") }}
                            dokumen akan diarahkan ke karyawan yang masih aktif.
                        </p>
                    </div>
                </Message>

                <Message
                    v-if="unresolvedAmbiguousReferenceCount > 0"
                    severity="warn"
                    :closable="false"
                    class="mt-4"
                >
                    <div class="space-y-1 text-sm">
                        <p class="font-bold">
                            {{ Number(unresolvedAmbiguousReferenceCount).toLocaleString("id-ID") }}
                            ID duplikat belum dapat diputuskan.
                        </p>
                        <p>
                            {{ Number(preview.unresolved_ambiguous_reference_files ?? 0).toLocaleString("id-ID") }}
                            dokumen akan dilewati dan perlu diperiksa manual.
                        </p>
                    </div>
                </Message>

                <Message
                    v-if="!canRepair"
                    severity="warn"
                    :closable="false"
                    class="mt-4"
                >
                    <div class="space-y-1 text-sm">
                        <p class="font-bold">Perbaikan belum dapat dijalankan.</p>
                        <p v-if="Number(preview.conflict_count) > 0">
                            Ada {{ Number(preview.conflict_count).toLocaleString("id-ID") }} konflik
                            <span class="font-mono">source_file_id</span>.
                        </p>
                        <p v-if="Number(preview.candidate_files) === 0">
                            Tidak ada dokumen yang perlu dipetakan ulang.
                        </p>
                    </div>
                </Message>

                <div
                    v-if="preview.ambiguous_references?.length"
                    class="overflow-hidden rounded-2xl border border-amber-200 dark:border-amber-900/50"
                >
                    <div class="border-b border-amber-200 bg-amber-50 px-4 py-3 dark:border-amber-900/50 dark:bg-amber-950/30">
                        <p class="text-sm font-bold text-amber-800 dark:text-amber-200">ID karyawan duplikat</p>
                        <p class="mt-1 text-xs text-amber-700/80 dark:text-amber-200/70">
                            Maksimal 100 ID ditampilkan. Karyawan per ID dibatasi 10 baris.
                            Rehire diarahkan ke karyawan aktif; ID lain perlu diperiksa manual.
                        </p>
                    </div>
                    <div class="max-h-80 divide-y divide-amber-100 overflow-auto dark:divide-amber-900/40">
                        <div
                            v-for="ambiguous in preview.ambiguous_references"
                            :key="ambiguous.reference"
                            class="p-4"
                        >
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="rounded bg-amber-100 px-2 py-1 font-mono text-xs text-amber-900 dark:bg-amber-500/15 dark:text-amber-100">
                                    {{ ambiguous.reference }}
                                </span>
                                <span class="text-xs text-slate-500 dark:text-slate-400">
                                    dipakai oleh {{ Number(ambiguous.employee_count).toLocaleString("id-ID") }} karyawan
                                </span>
                                <Tag :severity="ambiguous.classification === 'rehire' ? 'success' : 'warn'">
                                    {{ ambiguous.classification === "rehire" ? "Rehire" : "Manual" }}
                                </Tag>
                            </div>
                            <p
                                v-if="ambiguous.classification === 'rehire'"
                                class="mt-2 text-xs font-medium text-emerald-700 dark:text-emerald-300"
                            >
                                Dokumen diarahkan ke {{ ambiguous.resolved_nip || "tanpa NIP" }}
                                · {{ ambiguous.resolved_name || "tanpa nama" }}
                            </p>
                            <div class="mt-2 grid gap-1 text-xs text-slate-600 dark:text-slate-300 sm:grid-cols-2">
                                <p
                                    v-for="employee in ambiguous.employees"
                                    :key="employee.id"
                                    class="truncate"
                                >
                                    {{ employee.nip || "Tanpa NIP" }} · {{ employee.nama || "Tanpa nama" }}
                                    · {{ employee.status_label || "Tanpa status" }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <div v-if="preview.conflicts.length" class="overflow-hidden rounded-2xl border border-red-200 dark:border-red-900/50">
                    <div class="border-b border-red-200 bg-red-50 px-4 py-3 dark:border-red-900/50 dark:bg-red-950/30">
                        <p class="text-sm font-bold text-red-700 dark:text-red-300">Dokumen konflik</p>
                    </div>
                    <div class="max-h-72 overflow-auto">
                        <table class="w-full min-w-[760px] text-left text-xs">
                            <thead class="sticky top-0 bg-white text-slate-500 dark:bg-slate-900 dark:text-slate-300">
                                <tr>
                                    <th class="px-3 py-2">File ID</th>
                                    <th class="px-3 py-2">Karyawan tujuan</th>
                                    <th class="px-3 py-2">Source file ID</th>
                                    <th class="px-3 py-2">Path</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-red-100 dark:divide-red-900/40">
                                <tr v-for="conflict in preview.conflicts" :key="conflict.file_id">
                                    <td class="px-3 py-2">{{ conflict.file_id }}</td>
                                    <td class="px-3 py-2">{{ conflict.target_nip }} · {{ conflict.target_name }}</td>
                                    <td class="px-3 py-2">{{ conflict.source_file_id }}</td>
                                    <td class="px-3 py-2 font-mono text-slate-500">{{ conflict.path }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="mt-5 rounded-2xl border border-slate-200 p-4 dark:border-slate-800">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">Pemeriksaan bucket S3</h3>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                            Memeriksa maksimal 10 dokumen terbaru tanpa menampilkan signed URL.
                        </p>
                    </div>
                    <Button
                        label="Cek Bucket"
                        icon="pi pi-cloud"
                        severity="secondary"
                        outlined
                        :loading="storageLoading"
                        @click="checkStorage"
                    />
                </div>
                <Message v-if="storageError" severity="error" :closable="false" class="mt-4">{{ storageError }}</Message>
                <ProgressBar v-if="storageLoading" mode="indeterminate" class="mt-4" />
                <template v-if="storage">
                    <div class="mt-4 grid grid-cols-3 gap-3">
                        <div class="rounded-xl bg-slate-50 p-3 dark:bg-slate-950/30">
                            <p class="text-xs text-slate-400">Diperiksa</p>
                            <p class="mt-1 text-lg font-bold">{{ storage.checked }}</p>
                        </div>
                        <div class="rounded-xl bg-emerald-50 p-3 dark:bg-emerald-500/10">
                            <p class="text-xs text-emerald-600 dark:text-emerald-300">File ditemukan</p>
                            <p class="mt-1 text-lg font-bold text-emerald-700 dark:text-emerald-300">{{ storage.existing }}</p>
                        </div>
                        <div class="rounded-xl bg-sky-50 p-3 dark:bg-sky-500/10">
                            <p class="text-xs text-sky-600 dark:text-sky-300">URL siap</p>
                            <p class="mt-1 text-lg font-bold text-sky-700 dark:text-sky-300">{{ storage.url_ready }}</p>
                        </div>
                    </div>
                    <div class="mt-3 space-y-2">
                        <div
                            v-for="sample in storage.samples"
                            :key="sample.path"
                            class="flex flex-col gap-1 rounded-lg border border-slate-200 px-3 py-2 text-xs dark:border-slate-800 sm:flex-row sm:items-center sm:justify-between"
                        >
                            <span class="min-w-0 truncate font-mono text-slate-500">{{ sample.path }}</span>
                            <span class="flex shrink-0 gap-2">
                                <Tag :severity="sample.exists ? 'success' : 'danger'">{{ sample.exists ? "File ada" : "File hilang" }}</Tag>
                                <Tag :severity="sample.url_ready ? 'success' : 'danger'">{{ sample.url_ready ? "URL siap" : "URL gagal" }}</Tag>
                            </span>
                        </div>
                    </div>
                    <p v-for="sample in storage.samples.filter((item) => item.error)" :key="`error-${sample.path}`" class="mt-1 text-xs text-red-600 dark:text-red-300">
                        {{ sample.error }}
                    </p>
                </template>
            </div>

            <div v-if="result" class="mt-5 rounded-2xl border border-emerald-200 bg-emerald-50/60 p-4 dark:border-emerald-500/30 dark:bg-emerald-500/10">
                <p class="text-sm font-bold text-emerald-900 dark:text-emerald-100">
                    {{ Number(result.repaired).toLocaleString("id-ID") }} dokumen berhasil dipetakan ulang.
                </p>
                <p class="mt-1 text-xs text-emerald-800/80 dark:text-emerald-200/80">
                    {{ Number(result.connected_files).toLocaleString("id-ID") }} terhubung ·
                    {{ Number(result.orphan_files).toLocaleString("id-ID") }} orphan ·
                    {{ Number(result.unmatched_reference_files).toLocaleString("id-ID") }} path tidak cocok ·
                    {{ Number(result.unresolved_ambiguous_reference_files ?? 0).toLocaleString("id-ID") }} dokumen ambigu dilewati
                </p>
            </div>
        </template>
    </Card>
</template>
