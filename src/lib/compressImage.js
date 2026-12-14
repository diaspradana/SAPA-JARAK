function loadImage(file) {
  return new Promise((resolve, reject) => {
    const url = URL.createObjectURL(file);
    const image = new Image();
    image.onload = () => {
      URL.revokeObjectURL(url);
      resolve(image);
    };
    image.onerror = () => {
      URL.revokeObjectURL(url);
      reject(new Error('Gambar tidak dapat dibaca.'));
    };
    image.src = url;
  });
}

export default async function compressImage(file) {
  let source;
  let width;
  let height;
  let closeSource = false;

  if (typeof createImageBitmap === 'function') {
    source = await createImageBitmap(file);
    width = source.width;
    height = source.height;
    closeSource = true;
  } else {
    source = await loadImage(file);
    width = source.naturalWidth;
    height = source.naturalHeight;
  }

  const scale = Math.min(1, 1600 / Math.max(width, height));
  const canvas = document.createElement('canvas');
  canvas.width = Math.max(1, Math.round(width * scale));
  canvas.height = Math.max(1, Math.round(height * scale));
  const context = canvas.getContext('2d');
  if (!context) {
    if (closeSource) source.close();
    throw new Error('Gambar tidak dapat diproses pada perangkat ini.');
  }
  context.drawImage(source, 0, 0, canvas.width, canvas.height);
  if (closeSource) source.close();

  const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.8));
  if (!blob) throw new Error('Gambar tidak dapat dikompresi.');
  const name = file.name.replace(/\.[^.]+$/, '') || 'gambar';
  return new File([blob], `${name}.jpg`, { type: 'image/jpeg', lastModified: Date.now() });
}
