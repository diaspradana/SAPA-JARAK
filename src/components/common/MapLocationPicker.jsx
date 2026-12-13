import React, { useState } from 'react';
import { MapPin, Navigation } from 'lucide-react';

export default function MapLocationPicker({ 
  coordinates = { lat: -7.9045, lng: 112.1894 }, 
  onChange, 
  readOnly = false
}) {
  const [currentCoords, setCurrentCoords] = useState(coordinates);
  const [isLocating, setIsLocating] = useState(false);
  const [gpsStatus, setGpsStatus] = useState(null);

  const handleGetDeviceLocation = () => {
    if (!navigator.geolocation) {
      setGpsStatus("Perangkat tidak mendukung geolokasi.");
      return;
    }

    setIsLocating(true);
    setGpsStatus("Mengambil sinyal koordinat GPS...");

    navigator.geolocation.getCurrentPosition(
      (position) => {
        const newCoords = {
          lat: Number(position.coords.latitude.toFixed(6)),
          lng: Number(position.coords.longitude.toFixed(6)),
          accuracy: Math.round(position.coords.accuracy)
        };
        setCurrentCoords(newCoords);
        setIsLocating(false);
        setGpsStatus(`Akurasi GPS terverifikasi (±${newCoords.accuracy}m)`);
        if (onChange) onChange(newCoords);
      },
      (error) => {
        setIsLocating(false);
        setGpsStatus(error.message || "Koordinat GPS tidak dapat diambil.");
      },
      { enableHighAccuracy: true, timeout: 8000 }
    );
  };

  return (
    <div className="border border-neutral-300 rounded-lg overflow-hidden bg-white">
      
      {/* Map visual card with coordinates */}
      <div className="relative h-44 sm:h-52 bg-neutral-100 p-3 flex flex-col justify-between border-b border-neutral-200">
        
        {/* Header over map */}
        <div className="flex items-center justify-between z-10">
          <span className="px-2.5 py-1 bg-white/95 rounded border border-neutral-300 text-[11px] font-bold text-neutral-800 shadow-xs">
            Wilayah Administrasi Desa Jarak (Kec. Plosoklaten)
          </span>

          {!readOnly && (
            <button
              type="button"
              onClick={handleGetDeviceLocation}
              disabled={isLocating}
              className="inline-flex items-center gap-1.5 px-2.5 py-1 bg-primary-800 hover:bg-primary-900 text-white rounded text-xs font-semibold shadow-xs disabled:opacity-50"
            >
              <Navigation size={12} className={isLocating ? "animate-spin" : ""} />
              {isLocating ? "Mencari GPS..." : "Ambil GPS Lapangan"}
            </button>
          )}
        </div>

        {/* Center Marker */}
        <div className="self-center flex flex-col items-center z-10">
          <div className="w-8 h-8 rounded-full bg-primary-900 text-white flex items-center justify-center border-2 border-white shadow">
            <MapPin size={16} className="text-amber-300" />
          </div>
          <span className="mt-1 px-2 py-0.5 rounded bg-neutral-950/85 text-white text-[10px] font-mono shadow-xs">
            {currentCoords.lat.toFixed(6)}, {currentCoords.lng.toFixed(6)}
          </span>
        </div>

        <div className="flex items-center justify-between text-[11px] text-neutral-600 bg-white/90 px-2.5 py-1 rounded border border-neutral-200 z-10">
          <span>Koordinat survei</span>
        </div>
      </div>

      {/* Coordinate Display Bar */}
      <div className="p-3 bg-neutral-50 flex flex-wrap items-center justify-between gap-2 text-xs">
        <div className="flex items-center gap-2">
          <span className="font-bold text-neutral-700">Geotag:</span>
          <span className="font-mono bg-white px-2 py-0.5 rounded border border-neutral-300 text-neutral-900 text-[11px]">
            Lat: <b>{currentCoords.lat}</b> | Lng: <b>{currentCoords.lng}</b>
          </span>
        </div>

        {gpsStatus && (
          <span className="text-[11px] text-primary-800 font-semibold">
            {gpsStatus}
          </span>
        )}
      </div>

    </div>
  );
}
