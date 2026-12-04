/**
 * Stylized oncyber.io-style 3D Avatar overlay for Vma plus Station (PlayCanvas)
 * Replaces the default character visual mesh while preserving PlayCanvas physics,
 * movement, jumping, and camera controls.
 */
(function () {
    "use strict";

    var PINK_HEX = "#ff1468";
    var NAVY_HEX = "#131b2e";
    var SHOE_HEX = "#1c1c22";

    function createColor(hex) {
        var c = new pc.Color();
        c.fromString(hex);
        return c;
    }

    function createMat(opts) {
        var m = new pc.StandardMaterial();
        if (opts.diffuse) m.diffuse = createColor(opts.diffuse);
        if (opts.emissive) m.emissive = createColor(opts.emissive);
        if (typeof opts.emissiveIntensity === "number") {
            m.emissiveIntensity = opts.emissiveIntensity;
        }
        if (typeof opts.gloss === "number") m.gloss = opts.gloss;
        if (typeof opts.metalness === "number") m.metalness = opts.metalness;
        if (opts.diffuseMap) m.diffuseMap = opts.diffuseMap;
        if (opts.emissiveMap) m.emissiveMap = opts.emissiveMap;
        if (opts.opacityMap) {
            m.opacityMap = opts.opacityMap;
            m.blendType = pc.BLEND_NORMAL;
        }
        if (typeof opts.alphaTest === "number") m.alphaTest = opts.alphaTest;
        if (typeof opts.cull === "number") m.cull = opts.cull;
        m.update();
        return m;
    }

    function makeCanvasTexture(app, width, height, drawFn) {
        var canvas = document.createElement("canvas");
        canvas.width = width;
        canvas.height = height;
        var ctx = canvas.getContext("2d");
        drawFn(ctx, width, height);
        var tex = new pc.Texture(app.graphicsDevice, {
            width: width,
            height: height,
            format: pc.PIXELFORMAT_R8_G8_B8_A8,
            mipmaps: true
        });
        tex.setSource(canvas);
        return tex;
    }

    function createGlassesTexture(app) {
        return makeCanvasTexture(app, 256, 128, function (ctx, w, h) {
            ctx.fillStyle = "#0b0b0e";
            ctx.fillRect(0, 0, w, h);

            // Subtle frame highlight
            ctx.strokeStyle = "#27272a";
            ctx.lineWidth = 6;
            ctx.strokeRect(3, 3, w - 6, h - 6);

            // Draw two crisp white X eyes
            ctx.strokeStyle = "#ffffff";
            ctx.lineWidth = 14;
            ctx.lineCap = "round";

            var centers = [68, 188];
            var cy = 64;
            var r = 22;
            centers.forEach(function (cx) {
                ctx.beginPath();
                ctx.moveTo(cx - r, cy - r);
                ctx.lineTo(cx + r, cy + r);
                ctx.moveTo(cx + r, cy - r);
                ctx.lineTo(cx - r, cy + r);
                ctx.stroke();
            });
        });
    }

    function createShirtTexture(app) {
        return makeCanvasTexture(app, 512, 512, function (ctx, w, h) {
            ctx.fillStyle = "#f4f6fb";
            ctx.fillRect(0, 0, w, h);

            // Subtle blue cyber shoulder/edge shading
            var grad = ctx.createLinearGradient(0, 0, w, h);
            grad.addColorStop(0, "rgba(59, 130, 246, 0.16)");
            grad.addColorStop(0.5, "rgba(255, 255, 255, 0)");
            grad.addColorStop(1, "rgba(59, 130, 246, 0.16)");
            ctx.fillStyle = grad;
            ctx.fillRect(0, 0, w, h);

            // Blue file icon box in center
            var fx = 166;
            var fy = 150;
            var fw = 180;
            var fh = 210;

            ctx.strokeStyle = "#2563eb";
            ctx.lineWidth = 14;
            ctx.lineJoin = "round";
            ctx.beginPath();
            ctx.moveTo(fx, fy);
            ctx.lineTo(fx + fw - 44, fy);
            ctx.lineTo(fx + fw, fy + 44);
            ctx.lineTo(fx + fw, fy + fh);
            ctx.lineTo(fx, fy + fh);
            ctx.closePath();
            ctx.stroke();

            // Blue JPG banner
            ctx.fillStyle = "#2563eb";
            ctx.fillRect(fx + 14, fy + 86, fw - 28, 62);

            ctx.fillStyle = "#ffffff";
            ctx.font = "bold 44px Inter, Arial, sans-serif";
            ctx.textAlign = "center";
            ctx.textBaseline = "middle";
            ctx.fillText("JPG", w / 2, fy + 118);

            // Pink accent squiggles
            ctx.strokeStyle = "#ec4899";
            ctx.lineWidth = 6;
            ctx.beginPath();
            ctx.moveTo(fx + 22, fy + 56);
            ctx.lineTo(fx + 62, fy + 42);
            ctx.lineTo(fx + 98, fy + 64);
            ctx.lineTo(fx + 140, fy + 44);
            ctx.stroke();

            ctx.beginPath();
            ctx.moveTo(fx + 28, fy + 178);
            ctx.lineTo(fx + 74, fy + 162);
            ctx.lineTo(fx + 114, fy + 186);
            ctx.lineTo(fx + 154, fy + 168);
            ctx.stroke();
        });
    }

    function createSockTexture(app) {
        return makeCanvasTexture(app, 128, 256, function (ctx, w, h) {
            ctx.fillStyle = "#f1f5f9";
            ctx.fillRect(0, 0, w, h);

            // Two blue horizontal stripes near the top of the sock
            ctx.fillStyle = "#2563eb";
            ctx.fillRect(0, 34, w, 16);
            ctx.fillRect(0, 64, w, 16);
        });
    }

    function createNameTagTexture(app, label) {
        return makeCanvasTexture(app, 512, 128, function (ctx, w, h) {
            ctx.clearRect(0, 0, w, h);

            // Pill background
            var padX = 36;
            var padY = 20;
            var rw = w - padX * 2;
            var rh = h - padY * 2;
            var r = rh / 2;

            ctx.fillStyle = "rgba(18, 18, 24, 0.85)";
            ctx.beginPath();
            ctx.moveTo(padX + r, padY);
            ctx.lineTo(padX + rw - r, padY);
            ctx.arcTo(padX + rw, padY, padX + rw, padY + r, r);
            ctx.lineTo(padX + rw, padY + rh - r);
            ctx.arcTo(padX + rw, padY + rh, padX + rw - r, padY + rh, r);
            ctx.lineTo(padX + r, padY + rh);
            ctx.arcTo(padX, padY + rh, padX, padY + rh - r, r);
            ctx.lineTo(padX, padY + r);
            ctx.arcTo(padX, padY, padX + r, padY, r);
            ctx.closePath();
            ctx.fill();

            ctx.strokeStyle = "rgba(255, 255, 255, 0.28)";
            ctx.lineWidth = 4;
            ctx.stroke();

            // Pink avatar dot
            ctx.fillStyle = PINK_HEX;
            ctx.beginPath();
            ctx.arc(padX + 46, h / 2, 18, 0, Math.PI * 2);
            ctx.fill();

            // Name text
            ctx.fillStyle = "#ffffff";
            ctx.font = "600 40px Inter, Arial, sans-serif";
            ctx.textAlign = "left";
            ctx.textBaseline = "middle";
            ctx.fillText((label || "Avatar").slice(0, 14), padX + 82, h / 2 + 2);
        });
    }

    function makePart(name, type, pos, scale, mat, rot) {
        var e = new pc.Entity(name);
        e.addComponent("render", {
            type: type,
            material: mat,
            castShadows: true,
            receiveShadows: true
        });
        e.setLocalPosition(pos[0], pos[1], pos[2]);
        e.setLocalScale(scale[0], scale[1], scale[2]);
        if (rot) e.setLocalEulerAngles(rot[0], rot[1], rot[2]);
        return e;
    }

    function hideDefaultMeshes(rootEntity) {
        var renders = rootEntity.findComponents("render");
        renders.forEach(function (r) {
            r.enabled = false;
        });
        var models = rootEntity.findComponents("model");
        models.forEach(function (m) {
            m.enabled = false;
        });
    }

    function buildOncyberRig(app, targetEntity) {
        var existing = targetEntity.findByName("OncyberAvatarRoot");
        if (existing) existing.destroy();

        hideDefaultMeshes(targetEntity);

        var pinkMat = createMat({
            diffuse: PINK_HEX,
            emissive: PINK_HEX,
            emissiveIntensity: 0.12,
            gloss: 0.45
        });
        var spikeMat = createMat({
            diffuse: PINK_HEX,
            emissive: "#ff2e7e",
            emissiveIntensity: 0.35,
            gloss: 0.3
        });
        var navyMat = createMat({ diffuse: NAVY_HEX, gloss: 0.25 });
        var shoeMat = createMat({ diffuse: SHOE_HEX, gloss: 0.35 });
        var frameMat = createMat({ diffuse: "#09090b", gloss: 0.7 });
        var collarMat = createMat({ diffuse: "#2563eb", gloss: 0.2 });

        var glassesMat = createMat({
            diffuse: "#ffffff",
            diffuseMap: createGlassesTexture(app),
            emissive: "#ffffff",
            emissiveMap: createGlassesTexture(app),
            emissiveIntensity: 0.25,
            gloss: 0.8
        });

        var shirtMat = createMat({
            diffuse: "#ffffff",
            diffuseMap: createShirtTexture(app),
            gloss: 0.2
        });

        var sockMat = createMat({
            diffuse: "#ffffff",
            diffuseMap: createSockTexture(app),
            gloss: 0.2
        });

        var root = new pc.Entity("OncyberAvatarRoot");
        // Align feet with PlayCanvas character capsule bottom
        root.setLocalPosition(0, 0, 0);

        // Torso (White JPG t-shirt)
        var torso = makePart("OC_Torso", "box", [0, 1.05, 0], [0.42, 0.50, 0.24], shirtMat);
        root.addChild(torso);

        // Blue collar accent
        var collar = makePart("OC_Collar", "cylinder", [0, 1.31, 0], [0.16, 0.06, 0.16], collarMat);
        root.addChild(collar);

        // Head (Hot pink sphere)
        var headGroup = new pc.Entity("OC_HeadGroup");
        headGroup.setLocalPosition(0, 1.56, 0);
        root.addChild(headGroup);

        var head = makePart("OC_Head", "sphere", [0, 0, 0], [0.40, 0.40, 0.40], pinkMat);
        headGroup.addChild(head);

        // Spiky magenta crown/halo triangles around head (like oncyber avatar)
        for (var i = 0; i < 9; i++) {
            var angle = (-72 + i * 18) * (Math.PI / 180);
            var dist = 0.255;
            var sx = Math.sin(angle) * dist;
            var sy = Math.cos(angle) * dist;
            var degZ = -(-72 + i * 18);
            var spike = makePart(
                "OC_Spike_" + i,
                "cone",
                [sx, sy, 0],
                [0.045, 0.09, 0.045],
                spikeMat,
                [0, 0, degZ]
            );
            headGroup.addChild(spike);
        }

        // Sunglasses front + arms (+Z or -Z depending on forward; PlayCanvas forward is -Z)
        var glassesFront = makePart("OC_GlassesFront", "box", [0, 0.01, -0.195], [0.34, 0.13, 0.04], glassesMat);
        headGroup.addChild(glassesFront);

        var armL = makePart("OC_GlassArmL", "box", [-0.175, 0.03, -0.08], [0.025, 0.025, 0.24], frameMat, [-8, 0, 0]);
        var armR = makePart("OC_GlassArmR", "box", [0.175, 0.03, -0.08], [0.025, 0.025, 0.24], frameMat, [-8, 0, 0]);
        headGroup.addChild(armL);
        headGroup.addChild(armR);

        // Arms (pivoted at shoulders)
        var leftArmPivot = new pc.Entity("OC_LeftArmPivot");
        leftArmPivot.setLocalPosition(-0.27, 1.24, 0);
        root.addChild(leftArmPivot);
        leftArmPivot.addChild(makePart("OC_SleeveL", "cylinder", [0, -0.05, 0], [0.13, 0.14, 0.13], collarMat));
        leftArmPivot.addChild(makePart("OC_ArmL", "cylinder", [0, -0.28, 0], [0.065, 0.44, 0.065], pinkMat));
        leftArmPivot.addChild(makePart("OC_HandL", "sphere", [0, -0.52, 0], [0.085, 0.095, 0.085], pinkMat));

        var rightArmPivot = new pc.Entity("OC_RightArmPivot");
        rightArmPivot.setLocalPosition(0.27, 1.24, 0);
        root.addChild(rightArmPivot);
        rightArmPivot.addChild(makePart("OC_SleeveR", "cylinder", [0, -0.05, 0], [0.13, 0.14, 0.13], collarMat));
        rightArmPivot.addChild(makePart("OC_ArmR", "cylinder", [0, -0.28, 0], [0.065, 0.44, 0.065], pinkMat));
        rightArmPivot.addChild(makePart("OC_HandR", "sphere", [0, -0.52, 0], [0.085, 0.095, 0.085], pinkMat));

        // Shorts waist
        var waist = makePart("OC_Waist", "box", [0, 0.76, 0], [0.40, 0.16, 0.23], navyMat);
        root.addChild(waist);

        // Legs (pivoted at hips)
        var leftLegPivot = new pc.Entity("OC_LeftLegPivot");
        leftLegPivot.setLocalPosition(-0.11, 0.70, 0);
        root.addChild(leftLegPivot);
        leftLegPivot.addChild(makePart("OC_ShortL", "cylinder", [0, -0.09, 0], [0.16, 0.20, 0.16], navyMat));
        leftLegPivot.addChild(makePart("OC_ThighL", "cylinder", [0, -0.27, 0], [0.075, 0.22, 0.075], pinkMat));
        leftLegPivot.addChild(makePart("OC_SockL", "cylinder", [0, -0.49, 0], [0.085, 0.26, 0.085], sockMat));
        leftLegPivot.addChild(makePart("OC_ShoeL", "box", [0, -0.65, -0.03], [0.11, 0.09, 0.20], shoeMat));

        var rightLegPivot = new pc.Entity("OC_RightLegPivot");
        rightLegPivot.setLocalPosition(0.11, 0.70, 0);
        root.addChild(rightLegPivot);
        rightLegPivot.addChild(makePart("OC_ShortR", "cylinder", [0, -0.09, 0], [0.16, 0.20, 0.16], navyMat));
        rightLegPivot.addChild(makePart("OC_ThighR", "cylinder", [0, -0.27, 0], [0.075, 0.22, 0.075], pinkMat));
        rightLegPivot.addChild(makePart("OC_SockR", "cylinder", [0, -0.49, 0], [0.085, 0.26, 0.085], sockMat));
        rightLegPivot.addChild(makePart("OC_ShoeR", "box", [0, -0.65, -0.03], [0.11, 0.09, 0.20], shoeMat));

        // Floating name tag above head
        var tagTex = createNameTagTexture(app, window.OC_AVATAR_NAME || "Avatar");
        var tagMat = createMat({
            diffuse: "#ffffff",
            diffuseMap: tagTex,
            emissive: "#ffffff",
            emissiveMap: tagTex,
            emissiveIntensity: 0.85,
            opacityMap: tagTex,
            alphaTest: 0.1,
            cull: pc.CULLFACE_NONE
        });
        var nameTag = makePart("OC_NameTag", "plane", [0, 1.98, 0], [0.75, 1, 0.19], tagMat, [90, 0, 0]);
        nameTag.render.castShadows = false;
        root.addChild(nameTag);

        targetEntity.addChild(root);

        // Animate walk/idle/head bob & billboard name tag
        var walkPhase = 0;
        var lastPos = targetEntity.getPosition().clone();

        var onUpdate = function (dt) {
            if (!root || root._destroyed || !targetEntity || targetEntity._destroyed) {
                app.off("update", onUpdate);
                return;
            }

            var curPos = targetEntity.getPosition();
            var dx = curPos.x - lastPos.x;
            var dz = curPos.z - lastPos.z;
            var speed = Math.sqrt(dx * dx + dz * dz) / Math.max(dt, 0.001);
            lastPos.copy(curPos);

            var isMoving = speed > 0.15;
            if (isMoving) {
                walkPhase += dt * Math.min(14, 7 + speed * 1.4);
                var swing = Math.sin(walkPhase) * 32;
                leftLegPivot.setLocalEulerAngles(swing, 0, 0);
                rightLegPivot.setLocalEulerAngles(-swing, 0, 0);
                leftArmPivot.setLocalEulerAngles(-swing * 0.75, 0, 4);
                rightArmPivot.setLocalEulerAngles(swing * 0.75, 0, -4);
                headGroup.setLocalPosition(0, 1.56 + Math.abs(Math.sin(walkPhase)) * 0.025, 0);
            } else {
                walkPhase += dt * 2.2;
                leftLegPivot.setLocalEulerAngles(0, 0, 0);
                rightLegPivot.setLocalEulerAngles(0, 0, 0);
                leftArmPivot.setLocalEulerAngles(Math.sin(walkPhase) * 2, 0, 5);
                rightArmPivot.setLocalEulerAngles(-Math.sin(walkPhase) * 2, 0, -5);
                headGroup.setLocalPosition(0, 1.56 + Math.sin(walkPhase) * 0.012, 0);
            }

            // Hide avatar in 1st-person close zoom
            if (window.globalPlayerCamera) {
                var camPos = window.globalPlayerCamera.getPosition();
                var camDist = camPos.distance(curPos);
                root.enabled = camDist > 0.65;

                // Keep name tag facing camera
                nameTag.lookAt(camPos);
                nameTag.rotateLocal(90, 0, 0);
            }
        };

        app.on("update", onUpdate);
    }

    function applyOncyberAvatarToActiveCharacter() {
        var app = typeof pc !== "undefined" && pc.Application ? pc.Application.getApplication() : null;
        if (!app) return;

        var cmEntity = app.root.findByName("CharactersManager");
        var target = null;
        if (cmEntity && cmEntity.script && cmEntity.script.characterManager) {
            target = cmEntity.script.characterManager.currentCharacterEntity;
        }
        if (!target) {
            var found = app.root.findByTag("localPlayer");
            if (found && found.length > 0) target = found[0];
        }
        if (target) {
            buildOncyberRig(app, target);
        }
    }

    function initHook() {
        var app = typeof pc !== "undefined" && pc.Application ? pc.Application.getApplication() : null;
        if (!app) {
            setTimeout(initHook, 150);
            return;
        }

        app.on("SceneManager:sceneChangeComplete", function () {
            setTimeout(applyOncyberAvatarToActiveCharacter, 120);
        });
        app.on("CharacterManager:SwapCharacter", function () {
            setTimeout(applyOncyberAvatarToActiveCharacter, 220);
        });

        // In case scene already completed before hook attached
        setTimeout(applyOncyberAvatarToActiveCharacter, 400);
    }

    initHook();
})();
