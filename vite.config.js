import { defineConfig } from "vite";
import laravel, { refreshPaths } from "laravel-vite-plugin";
import { bunny } from "laravel-vite-plugin/fonts";
import tailwindcss from "@tailwindcss/vite";

export default defineConfig({
    plugins: [
        laravel({
            input: ["resources/css/app.css", "resources/js/app.js", "resources/js/coin-rain.js"],
            refresh: [...refreshPaths, "app/Livewire/**"],
            fonts: [
                bunny("Geist", {
                    weights: [400, 500, 600],
                }),
                bunny("Geist Mono", {
                    weights: [400, 500],
                }),
            ],
        }),
        tailwindcss(),
    ],
    server: {
        host: true,
        hmr: {
            host: "localhost",
        },
        watch: {
            // Project workspaces and their builds live in storage/app: an agent edit must not reload the page.
            ignored: ["**/storage/framework/views/**", "**/storage/app/**"],
        },
    },
});
