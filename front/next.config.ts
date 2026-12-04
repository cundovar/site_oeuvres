import type { NextConfig } from "next";

/**
 * Décision du 4 décembre 2026 : les variantes d'images sont produites à la
 * volée par Next.js. Le backend ne sert que l'original, débarrassé de ses
 * métadonnées, sous `/medias/{id}/{nom}`. Aucun dérivé n'est stocké côté
 * Symfony, donc aucun état de traitement ni reprise après échec à gérer.
 */
const nextConfig: NextConfig = {
  cacheComponents: true,
  partialPrefetching: true,
  images: {
    // AVIF d'abord, WebP en repli ; le navigateur choisit selon ce qu'il sait lire.
    formats: ["image/avif", "image/webp"],
    // Largeurs retenues pour les images affichées en pleine largeur.
    deviceSizes: [480, 960, 1440, 1920],
    // Largeurs des images contraintes par leur conteneur (vignettes, grilles).
    imageSizes: [240, 320, 480],
    // Les originaux sont immuables : leur URL change si le média change.
    minimumCacheTTL: 31536000,
  },
  async rewrites() {
    const origine = process.env.BACK_ORIGIN ?? "http://localhost:18080";
    return [
      {
        source: "/api/admin/:path*",
        destination: `${origine}/api/admin/:path*`,
      },
      {
        source: "/api/:path*",
        destination: `${origine}/api/:path*`,
      },
      // Fichiers de médias : l'optimiseur d'images de Next les lit par ce chemin.
      {
        source: "/medias/:path*",
        destination: `${origine}/medias/:path*`,
      },
    ];
  },
};

export default nextConfig;
