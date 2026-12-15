import React, { useState } from 'react';
import { MapPin, Navigation, X } from 'lucide-react';
import { Button } from '../ui/button';

export default function MapLocationPicker({ coordinates = null, onChange, readOnly = false }) {
  const [currentCoords, setCurrentCoords] = useState(coordinates);
  const [isLocating, setIsLocating] = useState(false);
  const [gpsStatus, setGpsStatus] = useState('');

  const handleGetDeviceLocation = () => {
    if (!navigator.geolocation) {
      setGpsStatus('Perangkat tidak mendukung geolokasi.');
      return;
    }

    setIsLocating(true);
    setGpsStatus('Mengambil koordinat GPS...');

    navigator.geolocation.getCurrentPosition(
      (position) => {
        const newCoords = {
          lat: Number(position.coords.latitude.toFixed(6)),
          lng: Number(position.coords.longitude.toFixed(6))
        };
        setCurrentCoords(newCoords);
        setIsLocating(false);
        setGpsStatus('Koordinat berhasil diambil.');
        onChange?.(newCoords);
      },
      (error) => {
        setIsLocating(false);
        setGpsStatus(error.message || 'Koordinat GPS tidak dapat diambil.');
      },
      { enableHighAccuracy: true, timeout: 8000 }
    );
  };

  const clearLocation = () => {
    setCurrentCoords(null);
    setGpsStatus('Lokasi dihapus.');
    onChange?.(null);
  };

  return (
    <div className="rounded-lg border border-border bg-muted/30 p-4">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <p className="flex items-center gap-2 text-sm font-semibold text-foreground">
            <MapPin size={16} aria-hidden="true" /> Lokasi (opsional)
          </p>
          {currentCoords ? (
            <p className="mt-1 break-all font-mono text-xs text-muted-foreground">
              {currentCoords.lat}, {currentCoords.lng}
            </p>
          ) : (
            <p className="mt-1 text-xs text-muted-foreground">Lokasi belum ditambahkan.</p>
          )}
        </div>
        {!readOnly && (
          <div className="flex flex-wrap gap-2">
            <Button type="button" variant="outline" size="lg" onClick={handleGetDeviceLocation} disabled={isLocating}>
              <Navigation size={15} className="mr-2" aria-hidden="true" />
              {isLocating ? 'Mengambil lokasi...' : 'Gunakan lokasi perangkat'}
            </Button>
            {currentCoords && (
              <Button type="button" variant="ghost" size="lg" onClick={clearLocation}>
                <X size={15} className="mr-2" aria-hidden="true" /> Hapus
              </Button>
            )}
          </div>
        )}
      </div>
      {gpsStatus && <p className="mt-2 text-xs text-muted-foreground" aria-live="polite">{gpsStatus}</p>}
    </div>
  );
}
