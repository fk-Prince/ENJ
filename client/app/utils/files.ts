export const fileCount = (count: number) => `${count} ${count === 1 ? 'file' : 'files'}`;

export const fileSize = (bytes: number) =>
  bytes < 1024 * 1024 ? `${Math.max(1, Math.round(bytes / 1024))} KB` : `${(bytes / 1024 / 1024).toFixed(1)} MB`;

/** Which part of a picture to keep: zoom 1 fills the frame, x and y move the picture by parts of the frame. */
export interface Crop {
  zoom: number;
  x: number;
  y: number;
}

/** Crops a picture to this size before uploading, which also removes the location a phone puts in it. */
export const cropImage = async (file: File, width: number, height: number, { zoom, x, y }: Crop = { zoom: 1, x: 0, y: 0 }) => {
  let image: ImageBitmap;
  try {
    image = await createImageBitmap(file);
  } catch {
    throw new Error("This picture can't be opened. Use a JPG, PNG or WebP file.");
  }
  const scale = Math.max(width / image.width, height / image.height) * zoom;
  const canvas = Object.assign(document.createElement('canvas'), { width, height });
  canvas.getContext('2d')?.drawImage(
    image,
    (width - image.width * scale) / 2 + x * width,
    (height - image.height * scale) / 2 + y * height,
    image.width * scale,
    image.height * scale,
  );
  const blob = await new Promise<Blob | null>((done) => canvas.toBlob(done, 'image/webp', 0.85));
  if (!blob) throw new Error("This picture can't be used. Try another one.");
  // Browsers that can't write WebP make a PNG instead.
  return new File([blob], `picture.${blob.type.split('/')[1]}`, { type: blob.type });
};

const LONGEST_SIDE = 1600;

/** Makes a big photo smaller before uploading, in its own shape. This also removes where it was taken. */
export const shrinkImage = async (file: File, name?: string, crop?: Crop) => {
  const image = await createImageBitmap(file).catch(() => {
    throw new Error(`"${file.name}" can't be opened. Use a JPG, PNG or WebP file.`);
  });
  const width = image.width / (crop?.zoom ?? 1);
  const height = image.height / (crop?.zoom ?? 1);
  const scale = Math.min(1, LONGEST_SIDE / Math.max(width, height));
  const picture = await cropImage(file, Math.max(1, Math.round(width * scale)), Math.max(1, Math.round(height * scale)), crop);
  // Keeps the name people know, with the new file type.
  return name ? new File([picture], `${name.replace(/\.\w+$/, '')}.${picture.name.split('.').pop()}`, { type: picture.type }) : picture;
};
