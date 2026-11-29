<script setup>
import DocumentGallery from "@/Components/Admin/DocumentGallery.vue";

defineProps({
    employee: { type: Object, default: null },
    files: { type: Array, default: () => [] },
    documents: { type: Array, default: () => [] },
    editable: { type: Boolean, default: false },
    uploadMaxMb: { type: Number, default: 10 },
});
</script>

<template>
    <DocumentGallery
        title="Dokumen Karyawan"
        :description="`${files.length.toLocaleString('id-ID')} dokumen tersimpan di bucket payroll.`"
        :employee="employee"
        :files="files"
        :documents="documents"
        :editable="editable"
        :upload-max-mb="uploadMaxMb"
        empty-description="Dokumen akan muncul setelah applicant diterima atau diunggah admin."
    />
</template>
