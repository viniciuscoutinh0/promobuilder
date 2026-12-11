// The burst when a person's first AI assessment earns its nakanos (docs/design.md, "Avaliação de IA").
import confetti from 'canvas-confetti';

window.addEventListener('ai-assessment-rewarded', () => {
    // An open dialog sits in the top layer, above any z-index: the canvas must live inside it.
    const host = document.querySelector('dialog[open]') ?? document.body;
    const canvas = Object.assign(document.createElement('canvas'), {
        style: 'position: fixed; inset: 0; width: 100vw; height: 100vh; pointer-events: none; z-index: 50',
    });
    host.appendChild(canvas);

    const fire = confetti.create(canvas, { resize: true, disableForReducedMotion: true });
    Promise.all([
        fire({ particleCount: 80, spread: 70, origin: { x: 0.25, y: 0.7 } }),
        fire({ particleCount: 80, spread: 70, origin: { x: 0.75, y: 0.7 } }),
    ]).finally(() => canvas.remove());
});
