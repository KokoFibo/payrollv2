<script setup>
import { Head, Link, router, usePage } from "@inertiajs/vue3";
import { computed, ref } from "vue";
import AdminLayout from "@/Layouts/AdminLayout.vue";
import PageHeader from "@/Components/Admin/PageHeader.vue";
import StatCard from "@/Components/Admin/StatCard.vue";
import EmptyState from "@/Components/Admin/EmptyState.vue";
import FrontendTableCell from "@/Components/Admin/FrontendTableCell.vue";

const props = defineProps({
    period: { type: Object, required: true },
    items: { type: Object, required: true },
    extraColumns: { type: Array, default: () => [] },
    tableSort: { type: Object, required: true },
});

const page = usePage();
const expandedRows = ref([]);
const sortField = ref(props.tableSort.field || null);
const sortOrder = ref(props.tableSort.direction === "desc" ? -1 : 1);
const visibleTableColumns = computed(() => props.extraColumns.filter(
    (column) => !column.sticky && column.type !== "payroll-detail",
));
const canMutate = computed(() => (
    Number(page.props.auth?.user?.role) >= 7
    || !page.props.auth?.can?.mutationLocked
));

const currency = new Intl.NumberFormat("id-ID", {
    style: "currency",
    currency: "IDR",
    maximumFractionDigits: 0,
});

function processPeriod() {
    router.post(route("admin.payroll.process", props.period.id), {}, { preserveScroll: true });
}

function regeneratePeriod() {
    router.post(route("admin.payroll.regenerate", props.period.id), {}, { preserveScroll: true });
}

function markPaid() {
    router.post(route("admin.payroll.pay", props.period.id), {}, { preserveScroll: true });
}

function onPage(event) {
    router.get(route("admin.payroll.show", props.period.id), {
        page: event.page + 1,
        sort: sortField.value,
        direction: sortOrder.value === 1 ? "asc" : "desc",
    }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function onSort(event) {
    sortField.value = event.sortField || null;
    sortOrder.value = event.sortOrder || 1;
    router.get(route("admin.payroll.show", props.period.id), {
        sort: sortField.value,
        direction: sortOrder.value === 1 ? "asc" : "desc",
    }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function printPage() {
    window.print();
}

function toggleRow(item) {
    expandedRows.value = expandedRows.value.some((row) => row.id === item.id)
        ? expandedRows.value.filter((row) => row.id !== item.id)
        : [...expandedRows.value, item];
}

function statusSeverity(status) {
    return { draft: "secondary", processed: "info", paid: "success" }[status] || "secondary";
}

function extraColumnLabel(data, column) {
    const value = data.extra_values?.[column.key];

    if (value === null || value === undefined || value === "") {
        return "-";
    }

    if (column.type === "currency") {
        return currency.format(Number(value));
    }

    if (column.type === "percent") {
        return `${Number(value).toLocaleString("id-ID")}%`;
    }

    if (column.type === "number") {
        return Number(value).toLocaleString("id-ID");
    }

    return String(value);
}
</script>

<template>
    <Head :title="period.name" />

    <AdminLayout>
        <div class="space-y-6">
            <PageHeader
                :title="period.name"
                :description="`Periode ${period.start_date} sampai ${period.end_date}. Tanggal pembayaran ${period.pay_date}.`"
                eyebrow="Payroll detail"
            >
                <template #actions>
                    <Link :href="route('admin.payroll.index')">
                        <Button label="Kembali" icon="pi pi-arrow-left" severity="secondary" outlined />
                    </Link>
                    <Button label="Print" icon="pi pi-print" severity="secondary" outlined @click="printPage" />
                    <Button v-if="canMutate && period.status === 'draft'" label="Hitung ulang" icon="pi pi-refresh" severity="secondary" outlined @click="regeneratePeriod" />
                    <Button v-if="canMutate && period.status === 'draft'" label="Proses payroll" icon="pi pi-check" severity="danger" @click="processPeriod" />
                    <Button v-if="canMutate && period.status === 'processed'" label="Tandai dibayar" icon="pi pi-wallet" severity="success" @click="markPaid" />
                </template>
            </PageHeader>

            <Tag :severity="statusSeverity(period.status)" class="px-3 py-2">{{ period.status_label }}</Tag>

            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                <StatCard label="Gross Payroll" :value="currency.format(period.total_gross)" description="Total pendapatan" icon="pi pi-arrow-up-right" tone="sky" />
                <StatCard label="Deductions" :value="currency.format(period.total_deductions)" description="Potongan dan BPJS" icon="pi pi-arrow-down-right" tone="amber" />
                <StatCard label="Net Payroll" :value="currency.format(period.total_net)" description="Jumlah dibayarkan" icon="pi pi-wallet" tone="emerald" />
                <StatCard label="Employer BPJS" :value="currency.format(period.total_employer_cost)" description="Kontribusi perusahaan" icon="pi pi-building" tone="brand" />
                <StatCard label="Company Cost" :value="currency.format(period.total_company_cost)" description="Net + employer BPJS" icon="pi pi-chart-line" tone="sky" />
            </div>

            <Message v-if="period.notes" severity="info" :closable="false">{{ period.notes }}</Message>
            <Message severity="secondary" :closable="false">
                Payroll masih draft. Setelah bonus, potongan, THR, attendance, atau cuti diubah, gunakan Hitung ulang.
            </Message>

            <Card class="overflow-hidden border border-slate-200/80 bg-white dark:border-slate-800 dark:bg-slate-900">
                <template #title>
                    <div class="flex items-center justify-between px-1">
                        <div>
                            <h2 class="text-base font-bold text-slate-950 dark:text-white">Rincian karyawan</h2>
                            <p class="mt-1 text-xs font-normal text-slate-500 dark:text-slate-400">{{ items.total.toLocaleString("id-ID") }} item payroll</p>
                        </div>
                    </div>
                </template>
                <template #content>
                    <DataTable
                        v-model:expanded-rows="expandedRows"
                        :value="items.data"
                        :paginator="true"
                        :rows="items.per_page"
                        :total-records="items.total"
                        :first="(items.current_page - 1) * items.per_page"
                        :lazy="true"
                        :sort-field="sortField"
                        :sort-order="sortOrder"
                        sort-mode="single"
                        scrollable
                        scroll-height="680px"
                        data-key="id"
                        @page="onPage"
                        @sort="onSort"
                    >
                        <template #empty>
                            <EmptyState title="Tidak ada item payroll" description="Periode ini dibuat saat belum ada karyawan aktif." icon="pi pi-inbox" />
                        </template>
                        <Column
                            v-for="column in visibleTableColumns"
                            :key="column.key"
                            :field="column.sort"
                            :header="column.label"
                            :sortable="Boolean(column.sort)"
                            :style="{ minWidth: `${column.width}px` }"
                        >
                            <template #body="{ data }">
                                <FrontendTableCell page="payroll" :column="column" :data="data" />
                            </template>
                        </Column>
                        <template v-if="false">
                        <Column header="Karyawan" style="min-width: 230px">
                            <template #body="{ data }">
                                <p class="font-semibold text-slate-900 dark:text-white">{{ data.employee.name }}</p>
                                <p class="text-xs text-slate-400">{{ data.employee.nip }} · {{ data.employee.position || "-" }}</p>
                            </template>
                        </Column>
                        <Column header="Department" style="min-width: 150px"><template #body="{ data }">{{ data.employee.department || "-" }}</template></Column>
                        <Column header="Hari" style="min-width: 125px">
                            <template #body="{ data }">
                                <p class="font-semibold">{{ data.work_days }}</p>
                                <p v-if="data.attendance_exempt" class="text-[11px] text-sky-600 dark:text-sky-300">Tanpa presensi</p>
                                <p v-else class="text-[11px] text-emerald-600 dark:text-emerald-300">Cuti {{ data.paid_leave_days }}</p>
                                <p v-if="data.unpaid_leave_days > 0" class="text-[11px] text-amber-600 dark:text-amber-300">Tidak dibayar {{ data.unpaid_leave_days }}</p>
                            </template>
                        </Column>
                        <Column header="Lembur" style="min-width: 110px"><template #body="{ data }">{{ data.overtime_hours }} jam</template></Column>
                        <Column header="Gaji Pokok" style="min-width: 135px"><template #body="{ data }">{{ currency.format(data.base_salary) }}</template></Column>
                        <Column header="Gaji Periode" style="min-width: 135px"><template #body="{ data }">{{ currency.format(data.regular_work_salary) }}</template></Column>
                        <Column header="Tunjangan" style="min-width: 125px"><template #body="{ data }">{{ currency.format(data.allowances) }}</template></Column>
                        <Column header="Bonus & THR" style="min-width: 190px">
                            <template #body="{ data }">
                                <p class="font-semibold">{{ currency.format(data.bonus + data.thr_salary) }}</p>
                                <p
                                    v-for="(adjustment, index) in data.adjustments.filter((item) => item.type === 'bonus')"
                                    :key="`bonus-${index}-${adjustment.name}`"
                                    class="mt-1 text-[11px] text-emerald-600 dark:text-emerald-300"
                                >
                                    {{ adjustment.name }} · {{ currency.format(adjustment.amount) }}
                                </p>
                            </template>
                        </Column>
                        <Column header="Gross" style="min-width: 130px"><template #body="{ data }">{{ currency.format(data.gross_salary) }}</template></Column>
                        <Column header="BPJS Karyawan" style="min-width: 135px"><template #body="{ data }">{{ currency.format(data.bpjs_employee + data.dependent_health) }}</template></Column>
                        <Column header="PPh 21" style="min-width: 120px"><template #body="{ data }">{{ currency.format(data.pph21) }}</template></Column>
                        <Column header="Potongan" style="min-width: 190px">
                            <template #body="{ data }">
                                <p class="font-semibold">{{ currency.format(data.total_deductions) }}</p>
                                <p
                                    v-for="(adjustment, index) in data.adjustments.filter((item) => item.type === 'deduction')"
                                    :key="`deduction-${index}-${adjustment.name}`"
                                    class="mt-1 text-[11px] text-amber-600 dark:text-amber-300"
                                >
                                    {{ adjustment.name }} · {{ currency.format(adjustment.amount) }}
                                </p>
                            </template>
                        </Column>
                        <Column header="Net" style="min-width: 140px">
                            <template #body="{ data }"><span class="font-extrabold text-slate-950 dark:text-white">{{ currency.format(data.net_salary) }}</span></template>
                        </Column>
                        <Column
                            v-for="column in extraColumns"
                            :key="column.key"
                            :field="column.sort"
                            :header="column.label"
                            sortable
                            :style="{ minWidth: `${column.width}px` }"
                        >
                            <template #body="{ data }">{{ extraColumnLabel(data, column) }}</template>
                        </Column>
                        </template>
                        <Column header="Detail" style="width: 80px">
                            <template #body="{ data }"><Button icon="pi pi-search" text rounded severity="secondary" aria-label="Lihat rincian" @click="toggleRow(data)" /></template>
                        </Column>
                        <template #expansion="{ data }">
                            <div class="grid gap-5 p-4 text-sm lg:grid-cols-3">
                                <div class="space-y-2 rounded-xl bg-slate-50 p-4 dark:bg-slate-800/60">
                                    <h3 class="font-bold text-slate-900 dark:text-white">Kehadiran</h3>
                                    <Tag v-if="data.attendance_exempt" severity="info">Exemption aktif</Tag>
                                    <p v-if="data.attendance_exempt">{{ data.attendance_exempt_reason }}</p>
                                    <p>Hari kerja: {{ data.work_days }}</p>
                                    <p>Cuti dibayar: {{ data.paid_leave_days }}</p>
                                    <p>Cuti tidak dibayar: {{ data.unpaid_leave_days }}</p>
                                    <p>Lembur: {{ data.overtime_hours }} jam</p>
                                    <p>Shift malam: {{ data.night_shift_units }}</p>
                                </div>
                                <div class="space-y-2 rounded-xl bg-slate-50 p-4 dark:bg-slate-800/60">
                                    <h3 class="font-bold text-slate-900 dark:text-white">BPJS Perusahaan</h3>
                                    <p>JHT: {{ currency.format(data.company_jht) }}</p>
                                    <p>JP: {{ currency.format(data.company_jp) }}</p>
                                    <p>JKK: {{ currency.format(data.company_jkk) }}</p>
                                    <p>JKM: {{ currency.format(data.company_jkm) }}</p>
                                    <p>Kesehatan: {{ currency.format(data.company_health) }}</p>
                                    <p class="font-semibold">Total employer: {{ currency.format(data.employer_cost_total) }}</p>
                                </div>
                                <div class="space-y-2 rounded-xl bg-slate-50 p-4 dark:bg-slate-800/60">
                                    <h3 class="font-bold text-slate-900 dark:text-white">BPJS & Pajak</h3>
                                    <p>JHT karyawan: {{ currency.format(data.employee_jht) }}</p>
                                    <p>JP karyawan: {{ currency.format(data.employee_jp) }}</p>
                                    <p>Kesehatan karyawan: {{ currency.format(data.employee_health) }}</p>
                                    <p>Tanggungan: {{ currency.format(data.dependent_health) }}</p>
                                    <p>Dasar pajak: {{ currency.format(data.taxable_income) }}</p>
                                    <p>TER {{ data.ter_category || "-" }} · {{ data.ter_rate }}%</p>
                                    <p>Status pajak: {{ data.tax_status }}</p>
                                    <p>Total company cost: {{ currency.format(data.total_company_cost) }}</p>
                                </div>
                            </div>
                        </template>
                    </DataTable>
                </template>
            </Card>
        </div>
    </AdminLayout>
</template>
