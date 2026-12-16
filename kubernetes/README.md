# Kubernetes Deployment para Senselab Core API (`v6.0.0 GA`)

Este directorio contiene los manifiestos Kustomize endurecidos (FASE 57 / `v6.0.0 GA`, validados con Kustomize `v5.4.3`) para desplegar **Senselab Core API** sobre **FrankenPHP + Laravel Octane** en un clúster Kubernetes.

## Estructura

```text
kubernetes/
├── base/                           # Configuración base endurecida (namespace senselab-core)
│   ├── namespace.yaml              # Namespace senselab-core
│   ├── serviceaccount.yaml         # ServiceAccount sin automount de token
│   ├── configmap.yaml              # Variables no sensibles (incluye APP_VERSION="6.0.0", OCTANE_SERVER=frankenphp)
│   ├── external-secret.yaml        # ExternalSecret (AWS Secrets Manager / Vault) — cero secretos en Git
│   ├── deployment.yaml             # API Deployment (FrankenPHP + Octane no-root uid=1000, readOnlyRootFilesystem)
│   ├── service.yaml                # Services (API :8000, MySQL :3306, Redis Cache, Redis Queue)
│   ├── ingress.yaml                # Ingress nginx con TLS y bloqueo 403 a /api/metrics* e /api/internal/*
│   ├── pvc.yaml                    # PersistentVolumeClaim compartido (RWO)
│   ├── statefulset.yaml            # MySQL 8.0 + Redis Dual (redis-cache + redis-queue con --requirepass)
│   ├── hpa.yaml                    # HorizontalPodAutoscaler (CPU 70% / Memoria 80%)
│   ├── pdb.yaml                    # PodDisruptionBudget (minAvailable: 1)
│   ├── networkpolicy.yaml          # Aislamiento de red L3/L4 por defecto
│   ├── jobs.yaml                   # Queue Workers (queue-fast / queue-heavy + queue:health) y Scheduler
│   ├── mysql-backup-cronjob.yaml   # Backup diario cifrado AES-256-CBC a S3
│   └── kustomization.yaml          # Kustomize base (app.kubernetes.io/version: "6.0.0")
└── overlays/
    ├── development/                # Overlay staging/dev (namePrefix: dev-, namespace: senselab-core-dev)
    │   └── kustomization.yaml
    └── production/                 # Overlay producción (namePrefix: prod-, namespace: senselab-core-prod)
        └── kustomization.yaml
```

## Requisitos Previos

1. **Clúster Kubernetes** (GKE, EKS, AKS, k3s o minikube)
2. **kubectl** y **kustomize** (`v5.4+`)
3. **Ingress Controller** (`ingress-nginx`) y **cert-manager** (TLS automático)
4. **External Secrets Operator** configurado con el `ClusterSecretStore` del clúster (reemplaza `secret.yaml` eliminado en `v6.0.0 GA`)

## Validación y Despliegue

### 1. Validar manifiestos y versión SemVer antes de aplicar

```bash
# Verificar consistencia de VERSION ("6.0.0") en base/kustomization.yaml, configmap.yaml e imágenes
make version-check

# Renderizar ambos overlays en seco (Kustomize)
kubectl kustomize kubernetes/overlays/development >/dev/null
kubectl kustomize kubernetes/overlays/production >/dev/null
```

### 2. Desplegar en Desarrollo / Staging

```bash
kubectl apply -k kubernetes/overlays/development
kubectl get all -n senselab-core-dev
```

### 3. Desplegar en Producción

```bash
kubectl apply -k kubernetes/overlays/production
kubectl get all -n senselab-core-prod
```

## Componentes (`v6.0.0 GA`)

### API (`senselab-core-api`)
- **Imagen:** `ghcr.io/sistemassenselab/senselab-core-api:v6.0.0` *(en CI/CD fijar por `@sha256:...`)*
- **Runtime:** Contenedor único **FrankenPHP + Laravel Octane** (`Dockerfile.frankenphp`), puerto `8000`, `uid=1000(laravel)`, `readOnlyRootFilesystem: true`, `capabilities.drop: [ALL]`.
- **Réplicas:** 2 base (`dev: 1`, `prod: 3`, HPA `3–20`).
- **Probes:** Startup/Liveness `GET /api/health/live`, Readiness `GET /api/health/ready`.

### MySQL (`mysql` StatefulSet)
- **Versión:** `8.0` con `volumeClaimTemplates` (`20Gi` base / `50Gi` prod).
- **Respaldo:** `mysql-backup-cronjob.yaml` con cifrado AES-256-CBC hacia S3.

### Redis Dual (`redis-cache` y `redis-queue`)
- **Versión:** `7-alpine` autenticados con `--requirepass`.
- **`redis-cache`:** Caché, sesiones y rate limiting (`allkeys-lru`).
- **`redis-queue`:** Colas de trabajo sin desalojo (`noeviction` + AOF).

### Queue Workers & Scheduler (`jobs.yaml`)
- **`senselab-core-queue-fast`:** Colas `hacienda,webhooks,emails,default` (`prod: 3` réplicas).
- **`senselab-core-queue-heavy`:** Colas `reports,imports,maintenance` (`prod: 2` réplicas, `terminationGracePeriodSeconds: 660`).
- **Liveness Probe:** `php artisan queue:health --connection=redis`.
- **Scheduler (`CronJob`):** `* * * * *` ejecutando `php artisan schedule:run --no-interaction`.

## Comandos Útiles

```bash
# Estado general en producción
kubectl get pods,hpa,pdb,ingress -n senselab-core-prod

# Logs del API (JSON estructurado W3C en stderr)
kubectl logs -f deployment/prod-senselab-core-api -n senselab-core-prod

# Logs de workers de colas
kubectl logs -f deployment/prod-senselab-core-queue-fast -n senselab-core-prod
kubectl logs -f deployment/prod-senselab-core-queue-heavy -n senselab-core-prod

# Ejecutar migraciones
kubectl exec -it deployment/prod-senselab-core-api -n senselab-core-prod -- php artisan migrate --force

# Verificar salud de colas manualmente
kubectl exec -it deployment/prod-senselab-core-queue-fast -n senselab-core-prod -- php artisan queue:health
```
