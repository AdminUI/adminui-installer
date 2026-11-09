<template>
    <StatusCard title="Can't connect to the database" :icon="DatabaseZap">
        <template #description> To install AdminUI you will need to connect a database. </template>
        <p
            v-if="databaseError"
            class="rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive"
        >
            {{ databaseError }}
        </p>
        <p>
            Please update your <code class="rounded bg-muted px-1.5 py-0.5">.env</code>
            file with the correct database credentials, then reload this page.
        </p>
        <p>
            If you are struggling with your setup, please contact us via the
            <a
                class="font-semibold text-primary hover:underline"
                href="https://adminui.co.uk"
                target="_blank"
                rel="noopener"
            >
                AdminUI website
            </a>
            . We offer basic installation from only &pound;49.99.
        </p>
    </StatusCard>
</template>

<script setup lang="ts">
import { DatabaseZap } from "lucide-vue-next";
import StatusCard from "@/components/StatusCard.vue";
import { getInstallerConfig } from "@/composables/useInstallerConfig";

const { databaseError } = getInstallerConfig();

defineOptions({ title: "Error connecting to database" });
</script>
