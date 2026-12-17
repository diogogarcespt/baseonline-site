# Base Online — site

Site da Base Online (https://baseonline.pt).

## Publicar alterações
1. GitHub Desktop: Commit e Push.
2. cPanel → Git Version Control → Manage → Pull or Deploy:
   "Update from Remote" e depois "Deploy HEAD Commit".

O ficheiro `.cpanel.yml` copia o site para `/home/diogogar/baseonline.pt/`.
Não apaga `.well-known`, `php.ini` nem `.user.ini` dessa pasta.
