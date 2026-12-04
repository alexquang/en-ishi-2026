/**
 * oncyber.io-style 3D Demo Video Screens & Art Frames for PlayCanvas
 * Spawns live-animated 3D video clip displays and additional art frames
 * around the spawn gallery without blocking player movement.
 */
(function () {
    "use strict";

    var activeVideoUpdaters = [];

    function createColor(hex) {
        var c = new pc.Color();
        c.fromString(hex);
        return c;
    }

    function makeVideoCanvas(width, height, mode) {
        var canvas = document.createElement("canvas");
        canvas.width = width;
        canvas.height = height;
        var ctx = canvas.getContext("2d");

        var draw = function (t) {
            if (mode === "neon") {
                var grad = ctx.createLinearGradient(0, 0, width, height);
                grad.addColorStop(0, "#09091a");
                grad.addColorStop(1, "#1e0b2e");
                ctx.fillStyle = grad;
                ctx.fillRect(0, 0, width, height);

                for (var i = 0; i < 6; i++) {
                    var y = height * 0.5 + Math.sin(t * 2.2 + i * 0.8) * 55;
                    ctx.strokeStyle = i % 2 === 0 ? "rgba(236, 72, 153, 0.75)" : "rgba(99, 102, 241, 0.75)";
                    ctx.lineWidth = 4;
                    ctx.beginPath();
                    for (var x = 0; x <= width; x += 16) {
                        var yy = y + Math.sin(x * 0.025 + t * 3 + i) * 26;
                        if (x === 0) ctx.moveTo(x, yy);
                        else ctx.lineTo(x, yy);
                    }
                    ctx.stroke();
                }
                ctx.fillStyle = "rgba(255,255,255,0.9)";
                ctx.font = "bold 26px Inter, Arial, sans-serif";
                ctx.fillText("NEON PULSE · 3D CLIP", 24, 44);
            } else if (mode === "holo") {
                ctx.fillStyle = "#06111c";
                ctx.fillRect(0, 0, width, height);

                var cx = width / 2;
                var cy = height / 2;
                for (var r = 1; r <= 5; r++) {
                    var rad = ((t * 45 + r * 36) % 180) + 12;
                    ctx.strokeStyle = "rgba(34, 211, 238, " + (1 - rad / 200).toFixed(2) + ")";
                    ctx.lineWidth = 3;
                    ctx.beginPath();
                    ctx.arc(cx, cy, rad, 0, Math.PI * 2);
                    ctx.stroke();
                }

                ctx.fillStyle = "#a855f7";
                ctx.beginPath();
                ctx.arc(cx + Math.cos(t * 1.8) * 60, cy + Math.sin(t * 2.1) * 40, 14, 0, Math.PI * 2);
                ctx.fill();

                ctx.fillStyle = "rgba(255,255,255,0.9)";
                ctx.font = "bold 26px Inter, Arial, sans-serif";
                ctx.fillText("HOLOGRAPHIC WAVE · CLIP", 24, 44);
            } else {
                ctx.fillStyle = "#09090b";
                ctx.fillRect(0, 0, width, height);

                ctx.strokeStyle = "rgba(168, 85, 247, 0.35)";
                ctx.lineWidth = 2;
                var offset = (t * 40) % 40;
                for (var gx = 0; gx < width; gx += 40) {
                    ctx.beginPath();
                    ctx.moveTo(gx, 0);
                    ctx.lineTo(gx, height);
                    ctx.stroke();
                }
                for (var gy = offset; gy < height; gy += 40) {
                    ctx.beginPath();
                    ctx.moveTo(0, gy);
                    ctx.lineTo(width, gy);
                    ctx.stroke();
                }

                for (var p = 0; p < 12; p++) {
                    var px = ((p * 73 + t * 80) % width);
                    var py = ((p * 47 + Math.sin(t + p) * 35 + height) % height);
                    ctx.fillStyle = p % 2 === 0 ? "#ec4899" : "#22d3ee";
                    ctx.fillRect(px, py, 8, 8);
                }

                ctx.fillStyle = "rgba(255,255,255,0.9)";
                ctx.font = "bold 26px Inter, Arial, sans-serif";
                ctx.fillText("METAVERSE GRID · CLIP", 24, 44);
            }
        };

        return { canvas: canvas, draw: draw };
    }

    function spawnScreenFrame(app, parent, opts) {
        var frameGroup = new pc.Entity(opts.name);
        frameGroup.setLocalPosition(opts.pos[0], opts.pos[1], opts.pos[2]);
        frameGroup.setLocalEulerAngles(0, opts.yaw || 0, 0);

        // Dark sleek outer frame
        var frameMat = new pc.StandardMaterial();
        frameMat.diffuse = createColor("#121218");
        frameMat.emissive = createColor("#1f1f2e");
        frameMat.emissiveIntensity = 0.3;
        frameMat.gloss = 0.6;
        frameMat.update();

        var backing = new pc.Entity(opts.name + "_Frame");
        backing.addComponent("render", { type: "box", material: frameMat });
        backing.setLocalScale(opts.width + 0.16, opts.height + 0.16, 0.08);
        frameGroup.addChild(backing);

        // Glowing neon trim bar at bottom
        var trimMat = new pc.StandardMaterial();
        trimMat.diffuse = createColor(opts.accent || "#ec4899");
        trimMat.emissive = createColor(opts.accent || "#ec4899");
        trimMat.emissiveIntensity = 0.9;
        trimMat.update();

        var trim = new pc.Entity(opts.name + "_Trim");
        trim.addComponent("render", { type: "box", material: trimMat });
        trim.setLocalPosition(0, -(opts.height / 2 + 0.05), 0.045);
        trim.setLocalScale(opts.width + 0.16, 0.04, 0.02);
        frameGroup.addChild(trim);

        // Screen surface
        var screenMat = new pc.StandardMaterial();
        screenMat.diffuse = createColor("#ffffff");
        screenMat.emissive = createColor("#ffffff");
        screenMat.emissiveIntensity = 0.85;
        screenMat.cull = pc.CULLFACE_NONE;

        if (opts.videoUrl) {
            var vid = document.createElement("video");
            vid.src = opts.videoUrl;
            vid.crossOrigin = "anonymous";
            vid.muted = true;
            vid.loop = true;
            vid.playsInline = true;
            vid.autoplay = true;
            vid.play().catch(function () {});

            var vTex = new pc.Texture(app.graphicsDevice, {
                format: pc.PIXELFORMAT_R8_G8_B8_A8,
                mipmaps: false,
                minFilter: pc.FILTER_LINEAR,
                magFilter: pc.FILTER_LINEAR,
                addressU: pc.ADDRESS_CLAMP_TO_EDGE,
                addressV: pc.ADDRESS_CLAMP_TO_EDGE
            });
            screenMat.diffuseMap = vTex;
            screenMat.emissiveMap = vTex;
            screenMat.update();

            activeVideoUpdaters.push({
                tex: vTex,
                videoEl: vid,
                time: Math.random() * 5,
                frameEntity: frameGroup,
                baseY: opts.pos[1]
            });
        } else if (opts.videoMode) {
            var vc = makeVideoCanvas(512, 288, opts.videoMode);
            var tex = new pc.Texture(app.graphicsDevice, {
                width: 512,
                height: 288,
                format: pc.PIXELFORMAT_R8_G8_B8_A8,
                mipmaps: false
            });
            vc.draw(0);
            tex.setSource(vc.canvas);
            screenMat.diffuseMap = tex;
            screenMat.emissiveMap = tex;
            screenMat.update();

            activeVideoUpdaters.push({
                tex: tex,
                vc: vc,
                time: Math.random() * 5,
                frameEntity: frameGroup,
                baseY: opts.pos[1]
            });
        } else if (opts.imageUrl) {
            screenMat.update();
            var img = new Image();
            img.crossOrigin = "anonymous";
            img.onload = function () {
                if (!frameGroup || frameGroup._destroyed) return;
                var imgTex = new pc.Texture(app.graphicsDevice, {
                    mipmaps: true
                });
                imgTex.setSource(img);
                screenMat.diffuseMap = imgTex;
                screenMat.emissiveMap = imgTex;
                screenMat.update();
            };
            img.src = opts.imageUrl;
        }

        var screen = new pc.Entity(opts.name + "_Screen");
        screen.addComponent("render", { type: "plane", material: screenMat });
        screen.setLocalPosition(0, 0, 0.046);
        screen.setLocalEulerAngles(90, 0, 0);
        screen.setLocalScale(opts.width, 1, opts.height);
        frameGroup.addChild(screen);

        parent.addChild(frameGroup);
    }

    function clearOldDemoScreens(app) {
        activeVideoUpdaters = [];
        var old = app.root.findByName("OncyberDemoScreensRoot");
        if (old) old.destroy();
    }

    function spawnDemoScreens() {
        var app = typeof pc !== "undefined" && pc.Application ? pc.Application.getApplication() : null;
        if (!app) return;

        clearOldDemoScreens(app);

        var root = new pc.Entity("OncyberDemoScreensRoot");
        var spawnPoints = app.root.findByTag("SpawnPoint");
        var origin = spawnPoints && spawnPoints.length > 0
            ? spawnPoints[0].getPosition().clone()
            : new pc.Vec3(0, 0, 0);

        root.setPosition(origin.x, origin.y, origin.z);
        app.root.addChild(root);

        // 3 Live animated or user-uploaded 3D video clip screens + 2 gallery art screens
        var userVideos = Array.isArray(window.OC_USER_VIDEOS) ? window.OC_USER_VIDEOS : [];
        var demoItems = [
            { name: "OC_Video_1", pos: [-5.2, 2.2, -5.8], yaw: 32,  width: 2.8, height: 1.6, videoUrl: userVideos[0] ? userVideos[0].url : "", videoMode: "neon", accent: "#ec4899" },
            { name: "OC_Video_2", pos: [0.0,  2.4, -7.2], yaw: 0,   width: 3.2, height: 1.8, videoUrl: userVideos[1] ? userVideos[1].url : "", videoMode: "holo", accent: "#22d3ee" },
            { name: "OC_Video_3", pos: [5.2,  2.2, -5.8], yaw: -32, width: 2.8, height: 1.6, videoUrl: userVideos[2] ? userVideos[2].url : "", videoMode: "grid", accent: "#a855f7" }
        ];

        var extraImages = Array.isArray(window.OC_DEMO_IMAGES) ? window.OC_DEMO_IMAGES : [];
        if (extraImages[0]) {
            demoItems.push({ name: "OC_Art_1", pos: [-6.8, 2.0, -1.8], yaw: 68, width: 2.2, height: 1.4, imageUrl: extraImages[0], accent: "#6366f1" });
        }
        if (extraImages[1]) {
            demoItems.push({ name: "OC_Art_2", pos: [6.8, 2.0, -1.8], yaw: -68, width: 2.2, height: 1.4, imageUrl: extraImages[1], accent: "#6366f1" });
        }

        demoItems.forEach(function (item) {
            spawnScreenFrame(app, root, item);
        });
    }

    function init() {
        var app = typeof pc !== "undefined" && pc.Application ? pc.Application.getApplication() : null;
        if (!app) {
            setTimeout(init, 150);
            return;
        }

        var accum = 0;
        app.on("update", function (dt) {
            if (activeVideoUpdaters.length === 0) return;
            accum += dt;
            // Update 3D video textures at ~24fps to keep WebGL smooth
            var shouldUpload = accum >= 0.042;
            if (shouldUpload) accum = 0;

            for (var i = 0; i < activeVideoUpdaters.length; i++) {
                var u = activeVideoUpdaters[i];
                u.time += dt;
                if (u.frameEntity && !u.frameEntity._destroyed) {
                    var p = u.frameEntity.getLocalPosition();
                    u.frameEntity.setLocalPosition(p.x, u.baseY + Math.sin(u.time * 1.4 + i) * 0.06, p.z);
                }
                if (shouldUpload && u.tex) {
                    if (u.videoEl && u.videoEl.readyState >= 2) {
                        u.tex.setSource(u.videoEl);
                    } else if (u.vc) {
                        u.vc.draw(u.time);
                        u.tex.upload();
                    }
                }
            }
        });

        app.on("SceneManager:sceneChangeComplete", function () {
            setTimeout(spawnDemoScreens, 250);
        });

        setTimeout(spawnDemoScreens, 600);
    }

    init();
})();
