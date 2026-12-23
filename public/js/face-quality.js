/*
 * Is this camera frame good enough to identify (or register) a face?
 *
 * Shared by the kiosk sign-in camera, "Register My Face" on the kiosk and
 * face registration on the Employees page, so a face is registered from the
 * same kind of frames it is later recognised from. A bad frame (blurred by
 * movement, too dark, turned away, too far) gives a face descriptor that is
 * off, which is what makes recognition miss people or pick the wrong one.
 *
 *   const result = faceQuality.check(detection, video, previousBox);
 *   result.ok       true when the frame can be used
 *   result.reason   why not: weak | far | centre | turned | moving | dark | bright
 *   result.message  what to tell the person
 */
(function () {

    const LIMITS = {
        // Detector confidence that this is a face. Low on purpose: the
        // sign-in camera uses a small, fast detector whose scores run
        // lower than registration's, and each detector call already
        // sets its own minimum. This only drops the shakiest finds.
        minScore: 0.5,
        minWidthRatio: 0.18,  // face width / frame width
        minWidthPx: 80,       // and at least this many pixels wide
        maxOffCentreX: 0.2,   // face centre from frame centre / frame width
        maxOffCentreY: 0.35,  // looser up/down: tall and short people at a fixed tablet
        maxTurn: 0.22,        // nose offset from between the eyes / eye distance
        maxTilt: 0.25,        // eye height difference / eye distance
        maxMove: 0.12,        // face moved since the last frame / face width
        // Average brightness of the face, 0-255. Only an underexposed or
        // blown-out face is refused: darker skin in normal light is well
        // above the lower limit, so it never blocks anyone for skin tone.
        minBrightness: 28,
        maxBrightness: 232,
    };

    const MESSAGES = {
        weak: 'Face not clear. Look straight at the camera.',
        far: 'Please move a little closer to the camera.',
        centre: 'Please move to the middle of the camera view.',
        turned: 'Please look straight at the camera.',
        moving: 'Hold still…',
        dark: 'Your face is too dark. Face the light, or move out of the shadow.',
        bright: 'Too much light behind or on your face. Move out of the glare.',
    };

    function centre(points) {
        return {
            x: points.reduce((s, p) => s + p.x, 0) / points.length,
            y: points.reduce((s, p) => s + p.y, 0) / points.length,
        };
    }

    function isFacingCamera(landmarks) {
        const leftEye = centre(landmarks.getLeftEye());
        const rightEye = centre(landmarks.getRightEye());
        const noseTip = landmarks.getNose()[3];

        const eyeDistance = Math.hypot(rightEye.x - leftEye.x, rightEye.y - leftEye.y);

        if (eyeDistance <= 0) {
            return false;
        }

        const turn = Math.abs(noseTip.x - (leftEye.x + rightEye.x) / 2) / eyeDistance;
        const tilt = Math.abs(rightEye.y - leftEye.y) / eyeDistance;

        return turn <= LIMITS.maxTurn && tilt <= LIMITS.maxTilt;
    }

    // Average brightness of the middle of the face (forehead to chin, no
    // background), from a tiny copy of that part of the frame.
    let canvas = null;

    function brightness(video, box) {
        try {
            if (!canvas) {
                canvas = document.createElement('canvas');
                canvas.width = 24;
                canvas.height = 24;
            }

            const context = canvas.getContext('2d', { willReadFrequently: true });

            context.drawImage(
                video,
                box.x + box.width * 0.2, box.y + box.height * 0.15,
                box.width * 0.6, box.height * 0.7,
                0, 0, 24, 24
            );

            const pixels = context.getImageData(0, 0, 24, 24).data;
            let sum = 0;

            for (let i = 0; i < pixels.length; i += 4) {
                sum += 0.299 * pixels[i] + 0.587 * pixels[i + 1] + 0.114 * pixels[i + 2];
            }

            return sum / (pixels.length / 4);

        } catch (error) {
            return null; // cannot measure: do not block on it
        }
    }

    function result(reason) {
        return { ok: reason === null, reason: reason, message: reason ? MESSAGES[reason] : '' };
    }

    function check(detection, video, previousBox) {
        const box = detection.detection.box;
        const width = video.videoWidth;
        const height = video.videoHeight;

        if (detection.detection.score < LIMITS.minScore) {
            return result('weak');
        }

        if (box.width / width < LIMITS.minWidthRatio || box.width < LIMITS.minWidthPx) {
            return result('far');
        }

        if (Math.abs(box.x + box.width / 2 - width / 2) / width > LIMITS.maxOffCentreX ||
            Math.abs(box.y + box.height / 2 - height / 2) / height > LIMITS.maxOffCentreY) {
            return result('centre');
        }

        if (!isFacingCamera(detection.landmarks)) {
            return result('turned');
        }

        // Moving between frames blurs the face.
        if (previousBox) {
            const moved = Math.hypot(
                (box.x + box.width / 2) - (previousBox.x + previousBox.width / 2),
                (box.y + box.height / 2) - (previousBox.y + previousBox.height / 2)
            ) / box.width;

            if (moved > LIMITS.maxMove) {
                return result('moving');
            }
        }

        const light = brightness(video, box);

        if (light !== null && light < LIMITS.minBrightness) {
            return result('dark');
        }

        if (light !== null && light > LIMITS.maxBrightness) {
            return result('bright');
        }

        return result(null);
    }

    window.faceQuality = {
        LIMITS: LIMITS,
        check: check,
        isFacingCamera: isFacingCamera,
    };
})();
