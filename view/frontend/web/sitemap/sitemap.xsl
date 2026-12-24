<?xml version="1.0" encoding="UTF-8"?>
<xsl:stylesheet version="1.0"
    xmlns:xsl="http://www.w3.org/1999/XSL/Transform"
    xmlns:s="http://www.sitemaps.org/schemas/sitemap/0.9"
    xmlns:h="http://www.w3.org/1999/xhtml"
    xmlns:i="http://www.google.com/schemas/sitemap-image/1.1"
    xmlns:v="http://www.google.com/schemas/sitemap-video/1.1"
    exclude-result-prefixes="s h i v">
    <xsl:output method="html" encoding="UTF-8"/>
    <xsl:template match="/">
        <html lang="en">
            <head>
                <title>XML Sitemap</title>
                <meta name="viewport" content="width=device-width, initial-scale=1"/>
                <style>
                    body{margin:2rem auto;max-width:75rem;padding:0 1rem;font:1rem/1.5 system-ui,sans-serif;color:#18223a;background:#f5f7fb}
                    h1{margin-bottom:.5rem;font-size:2rem}
                    table{background:white;border-collapse:collapse;width:100%}
                    th,td{padding:.65rem .8rem;text-align:left;border-bottom:1px solid #dce3ef}
                    th{background:#1c3557;color:white}
                    a{color:#164582;overflow-wrap:anywhere}
                    .table-wrap{overflow-x:auto}
                </style>
            </head>
            <body>
                <main>
                    <h1>XML Sitemap</h1>
                    <xsl:choose>
                        <xsl:when test="s:urlset">
                            <p><xsl:value-of select="count(s:urlset/s:url)"/> URLs</p>
                            <div class="table-wrap">
                                <table>
                                    <thead><tr><th scope="col">URL</th><th scope="col">Last modified</th><th scope="col">Change frequency</th><th scope="col">Priority</th><th scope="col">Languages</th><th scope="col">Images</th><th scope="col">Videos</th></tr></thead>
                                    <tbody>
                                        <xsl:for-each select="s:urlset/s:url">
                                            <tr>
                                                <td><a href="{s:loc}"><xsl:value-of select="s:loc"/></a></td>
                                                <td><xsl:value-of select="s:lastmod"/></td>
                                                <td><xsl:value-of select="s:changefreq"/></td>
                                                <td><xsl:value-of select="s:priority"/></td>
                                                <td><xsl:value-of select="count(h:link)"/></td>
                                                <td><xsl:value-of select="count(i:image)"/></td>
                                                <td><xsl:value-of select="count(v:video)"/></td>
                                            </tr>
                                        </xsl:for-each>
                                    </tbody>
                                </table>
                            </div>
                        </xsl:when>
                        <xsl:otherwise>
                            <ul>
                                <xsl:for-each select="s:sitemapindex/s:sitemap">
                                    <li><a href="{s:loc}"><xsl:value-of select="s:loc"/></a></li>
                                </xsl:for-each>
                            </ul>
                        </xsl:otherwise>
                    </xsl:choose>
                </main>
            </body>
        </html>
    </xsl:template>
</xsl:stylesheet>
