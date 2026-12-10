import * as face from '@vladmandic/face-api';

let loading;
export function loadFace() {
    loading ??= Promise.all([
        face.nets.tinyFaceDetector.loadFromUri('/models/face'),
        face.nets.faceLandmark68Net.loadFromUri('/models/face'),
        face.nets.faceRecognitionNet.loadFromUri('/models/face'),
    ]).catch(error => {
        loading = undefined;
        throw error;
    });
    return loading;
}

function detectLandmarks(image) {
    return face.detectAllFaces(image, new face.TinyFaceDetectorOptions({ inputSize: 320 })).withFaceLandmarks();
}

export async function detectFaces(image, descriptor = true) {
    const detection = detectLandmarks(image);
    return descriptor ? detection.withFaceDescriptors() : detection;
}

export async function describeFace(image, detection) {
    const [alignedFace] = await face.extractFaces(image, [detection.alignedRect.box]);
    return face.computeFaceDescriptor(alignedFace);
}
