<script setup>
import { computed, ref } from "vue";
import { Head, Link, router, useForm } from "@inertiajs/vue3";
import AdminLayout from "@/Layouts/AdminLayout.vue";
import PageHeader from "@/Components/Admin/PageHeader.vue";
import FormField from "@/Components/Admin/FormField.vue";
import EmptyState from "@/Components/Admin/EmptyState.vue";
import PeriodicSalaryAdjustmentPanel from "@/Components/Admin/PeriodicSalaryAdjustmentPanel.vue";

const props = defineProps({
    histories: { type: Object, required: true },
    batches: { type: Array, required: true },
    filters: { type: Object, required: true },
    sources: { type: Array, required: true },
    initialTab: { type: String, default: "history" },
    periodicAdjustments: { type: Object, required: true },
    periodicFilters: { type: Object, required: true },
    periodicOptions: { type: Object, required: true },
    periodicMeta: { type: Object, required: true },
    periodicOperations: { type: Array, required: true },
    canAdjustMinimumSalary: { type: Boolean, default: false },
});

const activeTab = ref(props.initialTab);
const dialogVisible = ref(false);
const fileInputKey = ref(0);
const search = ref(props.filters.search);
const sourceFilter = ref(props.filters.source);
const periodFilter = ref(props.filters.period);
const form = useForm({
    period_month: new Date().toISOString().slice(0, 7),
    file: null,
});
const sourceOptions = computed(() => [
    { value: "", label: "Semua sumber" },
    ...props.sources,
]);

const currency = new Intl.NumberFormat("id-ID", {
    style: "currency",
    currency: "IDR",
    maximumFractionDigits: 0,
});

function openUpload() {
    form.reset();
    form.clearErrors();
    form.period_month = new Date().toISOString().slice(0, 7);
    fileInputKey.value++;
    dialogVisible.value = true;
}

function chooseFile(event) {
    form.file = event.target.files?.[0] ?? null;
}

function submitUpload() {
    form.post(route("admin.employees.salary-adjustments.store"), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            dialogVisible.value = false;
        },
    });
}

function applyFilters() {
    router.get(route("admin.employees.salary-adjustments.index"), {
        tab: "history",
        search: search.value,
        source: sourceFilter.value,
        period: periodFilter.value,
    }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function goToPage(page) {
    router.get(route("admin.employees.salary-adjustments.index"), {
        tab: "history",
        search: search.value,
        source: sourceFilter.value,
        period: periodFilter.value,
        page,
    }, {
        preserveState: true,
        preserveScroll: true,
    });
}

function money(value) {
    return value === null || value === undefined ? "-" : currency.format(value);
}

function signedMoney(value) {
    if (value === null || value === undefined) {
        return "-";
    }

    return `${value > 0 ? "+" : ""}${currency.format(value)}`;
}

function hasSalary(history) {
    return history.new_base_salary !== null;
}

function hasOvertime(history) {
    return history.new_overtime_salary !== null;
}

function hasThr(history) {
    return history.new_thr_amount !== null || history.old_thr_amount !== null
        || history.new_thr_period !== null || history.old_thr_period !== null;
}

function sourceSeverity(source) {
    return {
        bulk_import: "info",
        employee_edit: "secondary",
        periodic_adjustment: "success",
    }[source] || "secondary";
}

function undoStatusSeverity(status) {
    return {
        "Undo tersedia": "success",
        "Sudah di-undo": "info",
        "Undo kedaluwarsa": "danger",
        "Hasil Undo": "secondary",
    }[status] || "secondary";
}

function formatDateTime(value) {
    if (!value) {
        return "-";
    }

    return new Intl.DateTimeFormat("id-ID", {
        dateStyle: "medium",
        timeStyle: "short",
    }).format(new Date(value));
}

function switchTab(tab) {
    activeTab.value = tab;

    router.get(route("admin.employees.salary-adjustments.index"), {
        tab,
        ...(tab === "periodic" ? {
            periodic_tenure: props.periodicFilters.tenure,
            periodic_search: props.periodicFilters.search,
            periodic_company: props.periodicFilters.company_id,
            periodic_directorate: props.periodicFilters.directorate_id,
            periodic_department: props.periodicFilters.department_id,
            periodic_jabatan: props.periodicFilters.jabatan_id,
        } : {
            search: search.value,
            source: sourceFilter.value,
            period: periodFilter.value,
        }),
    }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}
</script>

<template>
    <Head title="Penyesuaian Gaji" />

    <AdminLayout>
        <div class="space-y-6">
            <PageHeader
                title="Penyesuaian Gaji"
                description="Kelola penyesuaian dari Excel dan rekomendasi gaji berkala dalam satu tempat."
                eyebrow="Employee compensation"
            >
                <template #actions>
                    <Link :href="route('admin.employees.index')">
                        <Button label="Kembali ke Employees" icon="pi pi-arrow-left" severity="secondary" outlined />
                    </Link>
                    <Button
                        v-if="activeTab === 'history'"
                        label="Upload Excel"
                        icon="pi pi-file-excel"
                        @click="openUpload"
                    />
                </template>
            </PageHeader>

            <div class="inline-flex rounded-xl border border-slate-200 bg-white p-1 dark:border-slate-800 dark:bg-slate-900">
                <button
                    type="button"
                    class="rounded-lg px-4 py-2 text-sm font-semibold transition"
                    :class="activeTab === 'history'
                        ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-950'
                        : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800'"
                    @click="switchTab('history')"
                >
                    Upload & Riwayat
                </button>
                <button
                    type="button"
                    class="rounded-lg px-4 py-2 text-sm font-semibold transition"
                    :class="activeTab === 'periodic'
                        ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-950'
                        : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800'"
                    @click="switchTab('periodic')"
                >
                    Rekomendasi Gaji
                </button>
            </div>

            <template v-if="activeTab === 'history'">
            <Card class="border border-slate-200/80 bg-white dark:border-slate-800 dark:bg-slate-900">
                <template #title>
                    <div class="px-1">
                        <h2 class="text-base font-bold text-slate-950 dark:text-white">Riwayat perubahan</h2>
                        <p class="mt-1 text-xs font-normal text-slate-500 dark:text-slate-400">
                            Mencakup upload penyesuaian gaji dan edit Employee langsung.
                        </p>
                    </div>
                </template>
                <template #content>
                    <form class="mb-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_210px_180px_auto]" @submit.prevent="applyFilters">
                        <InputText v-model="search" placeholder="Cari nama atau NIP" class="w-full" />
                        <Select v-model="sourceFilter" :options="sourceOptions" option-label="label" option-value="value" class="w-full" />
                        <InputText v-model="periodFilter" type="month" class="w-full" />
                        <Button type="submit" label="Cari" icon="pi pi-search" />
                    </form>

                    <DataTable :value="histories.data" scrollable>
                        <template #empty>
                            <EmptyState title="Belum ada riwayat" description="Perubahan gaji dari upload atau edit Employee akan muncul di sini." icon="pi pi-history" />
                        </template>
                        <Column header="Tanggal" frozen style="min-width: 150px">
                            <template #body="{ data }">
                                {{ new Date(data.created_at).toLocaleDateString("id-ID") }}
                                <p class="mt-0.5 text-[11px] text-slate-400">{{ data.created_by || "-" }}</p>
                            </template>
                        </Column>
                        <Column header="Karyawan" style="min-width: 210px">
                            <template #body="{ data }">
                                <p class="font-semibold text-slate-900 dark:text-white">{{ data.employee.name }}</p>
                                <p class="text-xs text-slate-500">{{ data.employee.nip }}</p>
                            </template>
                        </Column>
                        <Column header="Sumber" style="min-width: 150px">
                            <template #body="{ data }">
                                <Tag :value="data.source_label" :severity="sourceSeverity(data.source)" />
                                <p v-if="data.batch" class="mt-1 max-w-40 truncate text-[11px] text-slate-400" :title="data.batch.filename">
                                    {{ data.batch.filename }}
                                </p>
                            </template>
                        </Column>
                        <Column header="Undo" style="min-width: 170px">
                            <template #body="{ data }">
                                <Tag :severity="undoStatusSeverity(data.undo_status)">{{ data.undo_status }}</Tag>
                                <p v-if="data.undo_expires_at" class="mt-1 text-[11px] text-slate-400">
                                    s.d. {{ formatDateTime(data.undo_expires_at) }}
                                </p>
                            </template>
                        </Column>
                        <Column header="Periode" style="min-width: 100px">
                            <template #body="{ data }">{{ data.period_month || "-" }}</template>
                        </Column>
                        <Column header="Gaji Pokok" style="min-width: 200px">
                            <template #body="{ data }">
                                <template v-if="hasSalary(data)">
                                    <p class="text-xs text-slate-400">{{ money(data.old_base_salary) }} → {{ money(data.new_base_salary) }}</p>
                                    <p class="mt-1 font-semibold" :class="data.base_salary_delta >= 0 ? 'text-emerald-600 dark:text-emerald-300' : 'text-rose-600 dark:text-rose-300'">
                                        {{ signedMoney(data.base_salary_delta) }}
                                    </p>
                                </template>
                                <span v-else class="text-slate-400">Tidak berubah</span>
                            </template>
                        </Column>
                        <Column header="Gaji Lembur" style="min-width: 200px">
                            <template #body="{ data }">
                                <template v-if="hasOvertime(data)">
                                    <p class="text-xs text-slate-400">{{ money(data.old_overtime_salary) }} → {{ money(data.new_overtime_salary) }}</p>
                                    <p class="mt-1 font-semibold" :class="data.overtime_salary_delta >= 0 ? 'text-emerald-600 dark:text-emerald-300' : 'text-rose-600 dark:text-rose-300'">
                                        {{ signedMoney(data.overtime_salary_delta) }}
                                    </p>
                                </template>
                                <span v-else class="text-slate-400">Tidak berubah</span>
                            </template>
                        </Column>
                        <Column header="THR" style="min-width: 185px">
                            <template #body="{ data }">
                                <template v-if="hasThr(data)">
                                    <p class="text-xs text-slate-400">{{ money(data.old_thr_amount) }} → {{ money(data.new_thr_amount) }}</p>
                                    <p class="mt-1 text-xs font-semibold text-sky-600 dark:text-sky-300">
                                        {{ data.new_thr_period || data.old_thr_period || "-" }}
                                    </p>
                                </template>
                                <span v-else class="text-slate-400">Tidak berubah</span>
                            </template>
                        </Column>
                        <Column header="Bonus" style="min-width: 140px">
                            <template #body="{ data }">
                                <span v-if="data.bonus_amount !== null" class="font-semibold text-emerald-600 dark:text-emerald-300">{{ money(data.bonus_amount) }}</span>
                                <span v-else class="text-slate-400">-</span>
                            </template>
                        </Column>
                        <Column header="Alasan" style="min-width: 240px">
                            <template #body="{ data }">
                                <p class="line-clamp-2">{{ data.reason || "-" }}</p>
                                <p v-if="data.notes" class="mt-1 line-clamp-1 text-[11px] text-slate-400">{{ data.notes }}</p>
                            </template>
                        </Column>
                    </DataTable>

                    <div v-if="histories.last_page > 1" class="mt-4 flex items-center justify-between gap-3">
                        <p class="text-xs text-slate-500">Halaman {{ histories.current_page }} dari {{ histories.last_page }}</p>
                        <div class="flex gap-2">
                            <Button label="Sebelumnya" size="small" severity="secondary" outlined :disabled="histories.current_page <= 1" @click="goToPage(histories.current_page - 1)" />
                            <Button label="Berikutnya" size="small" severity="secondary" outlined :disabled="histories.current_page >= histories.last_page" @click="goToPage(histories.current_page + 1)" />
                        </div>
                    </div>
                </template>
            </Card>

            <Card class="border border-slate-200/80 bg-white dark:border-slate-800 dark:bg-slate-900">
                <template #title>
                    <h2 class="px-1 text-base font-bold text-slate-950 dark:text-white">Batch upload terakhir</h2>
                </template>
                <template #content>
                    <DataTable :value="batches" size="small">
                        <template #empty>
                            <p class="py-4 text-center text-sm text-slate-400">Belum ada upload penyesuaian gaji.</p>
                        </template>
                        <Column field="filename" header="File" style="min-width: 260px" />
                        <Column field="period_month" header="Periode" style="min-width: 100px" />
                        <Column field="changed_rows" header="Karyawan berubah" style="min-width: 150px" />
                        <Column field="bonus_adjustments" header="Bonus sekali" style="min-width: 120px" />
                        <Column field="created_by" header="Diunggah oleh" style="min-width: 160px" />
                    </DataTable>
                </template>
            </Card>
            </template>

            <PeriodicSalaryAdjustmentPanel
                v-else
                :adjustments="periodicAdjustments"
                :filters="periodicFilters"
                :options="periodicOptions"
                :meta="periodicMeta"
                :operations="periodicOperations"
                :can-adjust-minimum-salary="canAdjustMinimumSalary"
            />
        </div>

        <Dialog v-model:visible="dialogVisible" modal header="Upload Penyesuaian Gaji" class="w-full max-w-xl">
            <form class="space-y-4" @submit.prevent="submitUpload">
                <FormField label="Periode efektif" :error="form.errors.period_month" required>
                    <InputText v-model="form.period_month" type="month" class="w-full" />
                </FormField>
                <FormField
                    label="File XLSX"
                    :error="form.errors.file"
                    hint="Gunakan satu workbook XLSX dari Template Department atau Directorate Super Admin. Maksimal 10 MB."
                    required
                >
                    <input
                        :key="fileInputKey"
                        type="file"
                        accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                        class="block w-full cursor-pointer rounded-xl border border-dashed border-slate-300 bg-white px-4 py-4 text-sm text-slate-600 file:mr-4 file:cursor-pointer file:rounded-lg file:border-0 file:bg-slate-900 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-white hover:border-slate-400 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:file:bg-slate-100 dark:file:text-slate-900"
                        @change="chooseFile"
                    />
                </FormField>
                <div class="rounded-xl border border-sky-200 bg-sky-50/70 p-4 text-xs leading-5 text-sky-800 dark:border-sky-500/20 dark:bg-sky-500/5 dark:text-sky-200">
                    Hanya kolom Gaji Sesudah, Perubahan Lemburan, dan Bonus yang diterapkan. Kolom kosong diabaikan. Bonus dibuat satu kali bayar melalui Bonus & Potongan dengan nama variable bonus. Jika satu baris gagal, seluruh file dibatalkan.
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <Button type="button" label="Batal" severity="secondary" text @click="dialogVisible = false" />
                    <Button type="submit" label="Terapkan" icon="pi pi-upload" :loading="form.processing" />
                </div>
            </form>
        </Dialog>
    </AdminLayout>
</template>
