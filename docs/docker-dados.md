# Dados do Docker (base de dados e ficheiros do WordPress)

Os volumes `db_data`, `wp_data` e `private_data` do `docker-compose.yml` são pastas do
anfitrião, em `CDF_DATA_DIR` (definido no `.env`; por omissão o `bin/setup.sh` usa `<projeto>/.data`).

## Nesta máquina (projeto no disco Seagate, exFAT)

O exFAT não guarda donos nem permissões, e o MariaDB precisa deles. Por isso os dados ficam num
disco virtual APFS (sensível a maiúsculas) guardado no Seagate:

- imagem: `/Volumes/Seagate Bas/Claude/Docker-Volumes.sparsebundle` (cresce até 200 GB conforme o uso)
- montada em: `/Volumes/ClaudeDocker`, incluída nos `mounts` do Colima (`~/.colima/default/colima.yaml`)
- este projeto: `CDF_DATA_DIR=/Volumes/ClaudeDocker/casadasfardas`

A ordem de arranque importa: **montar a imagem antes de arrancar o Colima** (o Colima só vê o
disco se ele já estiver montado quando a VM arranca).

```bash
hdiutil attach -nobrowse -owners on "/Volumes/Seagate Bas/Claude/Docker-Volumes.sparsebundle"
colima start
docker-compose up -d
```

Se o Colima já estava a correr sem o disco montado: montar a imagem e depois `colima restart`.
Para desligar o Seagate: `docker-compose stop`, `colima stop`, `hdiutil detach /Volumes/ClaudeDocker`.
