/**
 * Square crop geometry for the avatar cropper. The picture sits under a square viewport of `view` pixels;
 * `pan` is how far the picture's centre is from the viewport's centre, in viewport pixels.
 */

export interface Size {
    width: number;
    height: number;
}

export interface Pan {
    x: number;
    y: number;
}

export interface Crop {
    /** 1 shows the shorter side exactly filling the viewport; larger magnifies. */
    zoom: number;
    pan: Pan;
}

export interface SourceSquare {
    x: number;
    y: number;
    side: number;
}

export const MIN_ZOOM = 1;
export const MAX_ZOOM = 5;

export const clamp = (value: number, low: number, high: number): number =>
    Math.min(high, Math.max(low, value));

/** Pixels on screen per source pixel at this zoom. */
export function scaleFor(image: Size, view: number, zoom: number): number {
    return (view / Math.min(image.width, image.height)) * clamp(zoom, MIN_ZOOM, MAX_ZOOM);
}

/** Keeps the viewport covered by the picture: no empty edge may show. */
export function clampPan(pan: Pan, image: Size, view: number, zoom: number): Pan {
    const scale = scaleFor(image, view, zoom);
    const limitX = Math.max(0, (image.width * scale - view) / 2);
    const limitY = Math.max(0, (image.height * scale - view) / 2);
    return { x: clamp(pan.x, -limitX, limitX), y: clamp(pan.y, -limitY, limitY) };
}

/** Changes zoom about the viewport's centre, then re-clamps the pan. */
export function withZoom(crop: Crop, zoom: number, image: Size, view: number): Crop {
    const next = clamp(zoom, MIN_ZOOM, MAX_ZOOM);
    const ratio = next / crop.zoom;
    return {
        zoom: next,
        pan: clampPan({ x: crop.pan.x * ratio, y: crop.pan.y * ratio }, image, view, next),
    };
}

export function withPan(crop: Crop, dx: number, dy: number, image: Size, view: number): Crop {
    return {
        zoom: crop.zoom,
        pan: clampPan({ x: crop.pan.x + dx, y: crop.pan.y + dy }, image, view, crop.zoom),
    };
}

/** The square of source pixels the viewport currently shows. */
export function sourceSquare(crop: Crop, image: Size, view: number): SourceSquare {
    const scale = scaleFor(image, view, crop.zoom);
    return {
        x: image.width / 2 - (view / 2 + crop.pan.x) / scale,
        y: image.height / 2 - (view / 2 + crop.pan.y) / scale,
        side: view / scale,
    };
}

/** Dimensions after turning the picture by a multiple of 90 degrees. */
export function rotatedSize(image: Size, quarterTurns: number): Size {
    return Math.abs(quarterTurns) % 2 === 1 ? { width: image.height, height: image.width } : image;
}

/** The fresh crop after rotating or loading: centred, fully zoomed out. */
export const initialCrop = (): Crop => ({ zoom: MIN_ZOOM, pan: { x: 0, y: 0 } });
