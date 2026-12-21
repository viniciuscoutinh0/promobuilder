// 3D Nakano coins falling behind the hackathon of the AI event page (resources/views/events/ai.blade.php).
// Its own Vite entry, so only that page downloads Three.js. Coin model from the coin3d package: two textured
// faces and a milled gold edge. One InstancedMesh per part keeps the whole rain at three draw calls.
import * as THREE from 'three';
import { RoomEnvironment } from 'three/addons/environments/RoomEnvironment.js';

const RADIUS = 1;
const THICKNESS = 0.12;

function milledEdgeTexture() {
    const canvas = document.createElement('canvas');
    canvas.width = 512;
    canvas.height = 8;
    const g = canvas.getContext('2d');
    for (let i = 0; i < 512; i++) {
        const v = Math.round(128 + 127 * Math.sin((i / 512) * Math.PI * 2 * 64));
        g.fillStyle = `rgb(${v},${v},${v})`;
        g.fillRect(i, 0, 1, 8);
    }
    const texture = new THREE.CanvasTexture(canvas);
    texture.wrapS = THREE.RepeatWrapping;
    texture.repeat.set(3, 1);
    return texture;
}

// Coins fall down the two sides only, so none crosses the heading or the prize amounts in the middle.
function randomX(width) {
    const band = width * 0.26;
    return Math.random() < 0.5 ? Math.random() * band : width - Math.random() * band;
}

function start(canvas) {
    const host = canvas.parentElement;
    const renderer = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: true });
    renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
    renderer.outputColorSpace = THREE.SRGBColorSpace;
    renderer.toneMapping = THREE.ACESFilmicToneMapping;
    renderer.toneMappingExposure = 1.1;

    const scene = new THREE.Scene();
    const pmrem = new THREE.PMREMGenerator(renderer);
    scene.environment = pmrem.fromScene(new RoomEnvironment(), 0.04).texture;
    pmrem.dispose();
    scene.add(new THREE.AmbientLight(0xfff2d0, 0.25));
    const key = new THREE.DirectionalLight(0xffffff, 1.6);
    key.position.set(-3, 4, 5);
    const rim = new THREE.DirectionalLight(0xffd27a, 1.0);
    rim.position.set(4, -2, -3);
    scene.add(key, rim);

    // One world unit = one CSS pixel, y up from the bottom edge. Coins keep page coordinates (y down) and flip on draw.
    const camera = new THREE.OrthographicCamera(0, 1, 0, 1, -500, 500);

    const manager = new THREE.LoadingManager();
    const loader = new THREE.TextureLoader(manager);
    const anisotropy = renderer.capabilities.getMaxAnisotropy();
    const faceTex = loader.load(canvas.dataset.face);
    faceTex.colorSpace = THREE.SRGBColorSpace;
    faceTex.anisotropy = anisotropy;
    const bumpTex = loader.load(canvas.dataset.bump);
    const edgeTex = milledEdgeTexture();

    const frontGeo = new THREE.CircleGeometry(RADIUS, 64).translate(0, 0, THICKNESS / 2);
    const backGeo = new THREE.CircleGeometry(RADIUS, 64).rotateY(Math.PI).translate(0, 0, -THICKNESS / 2);
    const edgeGeo = new THREE.CylinderGeometry(RADIUS, RADIUS, THICKNESS, 96, 1, true).rotateX(Math.PI / 2);
    const faceMat = new THREE.MeshStandardMaterial({ map: faceTex, bumpMap: bumpTex, bumpScale: 2.5, metalness: 0.55, roughness: 0.32 });
    const edgeMat = new THREE.MeshStandardMaterial({ color: 0xe0a81c, metalness: 1, roughness: 0.28, bumpMap: edgeTex, bumpScale: 1 });

    const phone = () => host.clientWidth < 640;
    const count = 16;
    const parts = [
        new THREE.InstancedMesh(frontGeo, faceMat, count),
        new THREE.InstancedMesh(backGeo, faceMat, count),
        new THREE.InstancedMesh(edgeGeo, edgeMat, count),
    ];
    parts.forEach((part) => {
        part.instanceMatrix.setUsage(THREE.DynamicDrawUsage);
        part.frustumCulled = false;
        scene.add(part);
    });

    let width = 0;
    let height = 0;
    const coins = Array.from({ length: count }, (_, i) => ({ i }));
    const respawn = (coin, anywhere) => {
        coin.radius = 14 + Math.random() * 22;
        coin.x = randomX(width);
        coin.y = anywhere ? Math.random() * height : -coin.radius * 2;
        coin.speed = 70 + Math.random() * 90;
        coin.spin = new THREE.Vector3((Math.random() - 0.5) * 4, (Math.random() - 0.5) * 6, (Math.random() - 0.5) * 2);
        coin.rotation = new THREE.Euler(Math.random() * Math.PI, Math.random() * Math.PI, Math.random() * Math.PI);
    };

    const resize = () => {
        const fresh = width === 0;
        width = host.clientWidth;
        height = host.clientHeight;
        renderer.setSize(width, height, false);
        Object.assign(camera, { left: 0, right: width, top: height, bottom: 0 });
        camera.updateProjectionMatrix();
        if (fresh) coins.forEach((coin) => respawn(coin, true));
    };

    const matrix = new THREE.Matrix4();
    const quaternion = new THREE.Quaternion();
    const position = new THREE.Vector3();
    const scale = new THREE.Vector3();
    let last = 0;
    let frame = 0;

    const tick = (now) => {
        const dt = last ? Math.min((now - last) / 1000, 0.05) : 0;
        last = now;
        // Phones: half the coins at 60% size, so the narrow column stays readable.
        const shown = phone() ? count / 2 : count;
        const size = phone() ? 0.6 : 1;
        coins.forEach((coin) => {
            coin.y += coin.speed * dt;
            if (coin.y > height + coin.radius * 2) respawn(coin, false);
            coin.rotation.x += coin.spin.x * dt;
            coin.rotation.y += coin.spin.y * dt;
            coin.rotation.z += coin.spin.z * dt;
            const r = coin.i < shown ? coin.radius * size : 0;
            matrix.compose(position.set(coin.x, height - coin.y, 0), quaternion.setFromEuler(coin.rotation), scale.set(r, r, r));
            parts.forEach((part) => part.setMatrixAt(coin.i, matrix));
        });
        parts.forEach((part) => (part.instanceMatrix.needsUpdate = true));
        renderer.render(scene, camera);
        frame = requestAnimationFrame(tick);
    };

    const run = () => {
        if (!frame) frame = requestAnimationFrame(tick);
    };
    const pause = () => {
        cancelAnimationFrame(frame);
        frame = 0;
        last = 0;
    };

    new ResizeObserver(resize).observe(host);
    resize();

    // Draw only while the section is on screen.
    manager.onLoad = () => {
        host.dataset.coins3d = '';
        new IntersectionObserver(([entry]) => (entry.isIntersecting ? run() : pause())).observe(host);
    };
}

const canvas = document.querySelector('[data-coin-rain]');
if (canvas && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
    try {
        start(canvas);
    } catch {
        // No WebGL: the CSS coin rain stays.
    }
}
