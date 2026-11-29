<script setup>
import { ref, watch } from "vue";
import { useForm } from "@inertiajs/vue3";
import { useConfirm } from "primevue/useconfirm";

const props = defineProps({
    active: { type: Boolean, default: false },
    sourceDatabase: { type: String, required: true },
    result: { type: Object, default: null },
});

const confirm = useConfirm();
const preview = ref(null);
const previewLoading = ref(false);
const previewError = ref("");
const form = useForm({});
let loaded = false;

async function loadPreview(force = false) {
    if (previewLoading.value || (loaded && !force)) {
        return;
    }

    previewLoading.value = true;
    previewError.value = "";

    try {
        const response = await fetch(
            route("admin.developer-settings.payroll-adjustments.preview"),
            {
                credentials: "same-origin",
                headers: { Accept: "application/json" },
            },
        );
        const payload = await response.json();

        if (!response.ok) {
            throw new Error(payload.message || "Preview source gagal dimuat.");
        }

        preview.value = payload;
        loaded = true;
    } catch (error) {
        previewError.value = error.message;
    } finally {
        previewLoading.value = false;
    }
}

function startImport() {
    if (!preview.value || form.processing) {
        return;
    }

    confirm.require({
        message: `${Number(preview.value.new_adjustments).toLocaleString("id-ID")} transaksi baru akan dibuat dan ${Number(preview.value.updated_adjustments).toLocaleString("id-ID")} transaksi akan diperbarui. Data yang sama tidak akan digandakan.`,
        header: "Import bonus & potongan dari source database?",
        icon: "pi pi-database",
        rejectLabel: "Batal",
        acceptLabel: "Mulai Import",
        rejectClass: "p-button-secondary p-button-outlined",
        acceptClass: "p-button-danger",
        accept: () => {
            form.post(route("admin.developer-settings.payroll-adjustments.import"), {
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
                    <h2 class="text-base font-bold text-slate-950 dark:text-white">Import Bonus & Potongan dari Source DB</h2>
                    <p class="mt-1 max-w-3xl text-xs font-normal leading-5 text-slate-500 dark:text-slate-400">
                        Membaca tabel <span class="font-mono">bonuspotongans</span> dari
                        <span class="font-mono">{{ sourceDatabase || "DB_SOURCE_DATABASE" }}</span>,
                        memetakan UUID karyawan sumber ke NIP target, lalu membuat atau memperbarui transaksi bonus/potongan.
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button
                        label="Muat Preview"
                        icon="pi pi-refresh"
                        severity="secondary"
                        outlined
                        :loading="previewLoading"
                        @click="loadPreview(true)"
                    />
                    <Button
                        label="Import Sekarang"
                        icon="pi pi-database"
                        severity="danger"
                        :loading="form.processing"
                        :disabled="!preview || previewLoading"
                        @click="startImport"
                    />
                </div>
            </div>
        </template>

        <template #content>
            <Message v-if="form.errors.payroll_adjustment_import" severity="error" :closable="false" class="mb-4">
                {{ form.errors.payroll_adjustment_import }}
            </Message>
            <Message v-if="previewError" severity="error" :closable="false" class="mb-4">
                {{ previewError }}
            </Message>
            <ProgressBar v-if="previewLoading" mode="indeterminate" class="mb-4" />

            <div v-if="preview" class="space-y-5">
                <div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
                    <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                        <p class="text-xs text-slate-400">Baris source</p>
                        <p class="mt-1 text-xl font-bold text-slate-950 dark:text-white">{{ Number(preview.source_rows).toLocaleString("id-ID") }}</p>
                    </div>
                    <div class="rounded-xl border border-emerald-200 p-3 dark:border-emerald-900/50">
                        <p class="text-xs text-emerald-600 dark:text-emerald-300">Baris cocok</p>
                        <p class="mt-1 text-xl font-bold text-emerald-700 dark:text-emerald-300">{{ Number(preview.matched_rows).toLocaleString("id-ID") }}</p>
                    </div>
                    <div class="rounded-xl border border-amber-200 p-3 dark:border-amber-900/50">
                        <p class="text-xs text-amber-600 dark:text-amber-300">Tidak cocok</p>
                        <p class="mt-1 text-xl font-bold text-amber-700 dark:text-amber-300">{{ Number(preview.unmatched_rows).toLocaleString("id-ID") }}</p>
                    </div>
                    <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                        <p class="text-xs text-slate-400">Transaksi source</p>
                        <p class="mt-1 text-xl font-bold text-slate-950 dark:text-white">{{ Number(preview.planned_adjustments).toLocaleString("id-ID") }}</p>
                    </div>
                    <div class="rounded-xl border border-sky-200 p-3 dark:border-sky-500/30">
                        <p class="text-xs text-sky-600 dark:text-sky-300">Baru</p>
                        <p class="mt-1 text-xl font-bold text-sky-700 dark:text-sky-300">{{ Number(preview.new_adjustments).toLocaleString("id-ID") }}</p>
                    </div>
                    <div class="rounded-xl border border-violet-200 p-3 dark:border-violet-500/30">
                        <p class="text-xs text-violet-600 dark:text-violet-300">Diperbarui</p>
                        <p class="mt-1 text-xl font-bold text-violet-700 dark:text-violet-300">{{ Number(preview.updated_adjustments).toLocaleString("id-ID") }}</p>
                    </div>
                </div>

                <div class="grid gap-3 lg:grid-cols-[minmax(0,0.8fr)_minmax(0,1.2fr)]">
                    <div class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4 dark:border-slate-800 dark:bg-slate-950/30">
                        <p class="text-xs font-bold uppercase tracking-wide text-slate-400">Sumber data</p>
                        <dl class="mt-3 space-y-2 text-sm">
                            <div class="flex justify-between gap-4"><dt class="text-slate-500">Database</dt><dd class="font-mono font-semibold">{{ preview.source_database }}</dd></div>
                            <div class="flex justify-between gap-4"><dt class="text-slate-500">Tabel</dt><dd class="font-mono font-semibold">{{ preview.source_table }}</dd></div>
                            <div class="flex justify-between gap-4"><dt class="text-slate-500">Employee cocok</dt><dd class="font-semibold">{{ Number(preview.matched_employees).toLocaleString("id-ID") }}</dd></div>
                            <div class="flex justify-between gap-4"><dt class="text-slate-500">Periode</dt><dd class="font-semibold">{{ preview.date_from }} — {{ preview.date_to }}</dd></div>
                            <div class="flex justify-between gap-4"><dt class="text-slate-500">Tidak berubah</dt><dd class="font-semibold">{{ Number(preview.unchanged_adjustments).toLocaleString("id-ID") }}</dd></div>
                            <div class="flex justify-between gap-4"><dt class="text-slate-500">Variable baru</dt><dd class="font-semibold">{{ Number(preview.variables_to_create).toLocaleString("id-ID") }}</dd></div>
                        </dl>
                    </div>

                    <div class="overflow-hidden rounded-2xl border border-slate-200 dark:border-slate-800">
                        <div class="max-h-72 overflow-y-auto">
                            <table class="w-full text-left text-xs">
                                <thead class="sticky top-0 bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-300">
                                    <tr>
                                        <th class="px-3 py-2 font-semibold">Kolom source</th>
                                        <th class="px-3 py-2 font-semibold">Variable target</th>
                                        <th class="px-3 py-2 font-semibold">Jenis</th>
                                        <th class="px-3 py-2 text-right font-semibold">Nilai</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                    <tr v-for="category in preview.categories" :key="category.field">
                                        <td class="px-3 py-2 font-mono text-slate-600 dark:text-slate-300">{{ category.field }}</td>
                                        <td class="px-3 py-2 font-semibold text-slate-900 dark:text-white">{{ category.label }}</td>
                                        <td class="px-3 py-2">
                                            <Tag :severity="category.type === 'bonus' ? 'success' : 'warn'" class="text-[10px]">
                                                {{ category.type === "bonus" ? "Bonus" : "Potongan" }}
                                            </Tag>
                                        </td>
                                        <td class="px-3 py-2 text-right tabular-nums">{{ Number(category.records).toLocaleString("id-ID") }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="rounded-xl border border-sky-200 bg-sky-50/60 px-4 py-3 text-xs leading-5 text-sky-900 dark:border-sky-500/30 dark:bg-sky-500/10 dark:text-sky-100">
                    Setiap nilai non-zero menjadi transaksi satu kali pada tanggal source. Import dapat dijalankan ulang:
                    transaksi yang sama diperbarui, bukan diduplikasi. Baris dengan NIP yang tidak ditemukan pada company aktif dilewati.
                </div>
            </div>

            <div v-if="result" class="mt-5 rounded-2xl border border-emerald-200 bg-emerald-50/60 p-4 dark:border-emerald-500/30 dark:bg-emerald-500/10">
                <div class="flex items-center gap-2">
                    <i class="pi pi-check-circle text-emerald-600 dark:text-emerald-300" />
                    <p class="text-sm font-bold text-emerald-900 dark:text-emerald-100">Import selesai</p>
                </div>
                <p class="mt-1 text-xs text-emerald-800/80 dark:text-emerald-200/80">
                    {{ Number(result.created).toLocaleString("id-ID") }} dibuat ·
                    {{ Number(result.updated).toLocaleString("id-ID") }} diperbarui ·
                    {{ Number(result.unchanged).toLocaleString("id-ID") }} tidak berubah ·
                    {{ Number(result.unmatched_rows).toLocaleString("id-ID") }} baris source tidak cocok
                </p>
                <p class="mt-1 text-xs text-emerald-800/80 dark:text-emerald-200/80">
                    {{ Number(result.variables_created).toLocaleString("id-ID") }} variable baru ·
                    {{ Number(result.draft_periods_refreshed).toLocaleString("id-ID") }} payroll draft dihitung ulang
                </p>
            </div>
        </template>
    </Card>
</template>
