import { Head, usePage } from '@inertiajs/react';

interface SharedProps {
  name: string;
  app_url: string;
  [key: string]: unknown;
}

interface SeoProps {
  title: string;
  description: string;
  path: string;
  image?: string;
  type?: 'website' | 'product';
  jsonLd?: Record<string, unknown>;
  noIndex?: boolean;
}

export default function Seo({
  title,
  description,
  path,
  image = '/apple-touch-icon.png',
  type = 'website',
  jsonLd,
  noIndex = false,
}: SeoProps) {
  const { name, app_url: appUrl } = usePage<SharedProps>().props;
  const canonical = new URL(path, appUrl).toString();
  const imageUrl = new URL(image, appUrl).toString();

  return (
    <Head title={title}>
      <meta name="description" content={description} />
      <meta name="robots" content={noIndex ? 'noindex, nofollow' : 'index, follow'} />
      <link rel="canonical" href={canonical} />
      <meta property="og:locale" content="ru_RU" />
      <meta property="og:site_name" content={name} />
      <meta property="og:type" content={type} />
      <meta property="og:title" content={title} />
      <meta property="og:description" content={description} />
      <meta property="og:url" content={canonical} />
      <meta property="og:image" content={imageUrl} />
      <meta name="twitter:card" content="summary_large_image" />
      {jsonLd && (
        <script type="application/ld+json">
          {JSON.stringify(jsonLd)}
        </script>
      )}
    </Head>
  );
}
