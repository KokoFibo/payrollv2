<script setup>
import DocumentGallery from "@/Components/Admin/DocumentGallery.vue";

defineProps({
    files: { type: Array, default: () => [] },
});
</script>

<template>
    <DocumentGallery
        title="Dokumen Applicant"
        :description="`${files.length} dokumen tersimpan di bucket applicant.`"
        :files="files"
        empty-description="Dokumen akan muncul setelah pelamar mengunggah berkas."
    />
</template>
