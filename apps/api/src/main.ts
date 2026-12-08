import 'reflect-metadata';
import { NestFactory } from '@nestjs/core';
import { AppModule } from './app.module';
import { config } from './core/config';
import { ErrorFilter } from './core/error.filter';
import { OidcService } from './modules/identity/oidc/oidc.service';

async function bootstrap() {
  const app = await NestFactory.create(AppModule, { logger: ['log', 'warn', 'error'] });
  app.useGlobalFilters(new ErrorFilter());
  // OpenID Connect uçları (/oidc/…): sağlayıcı kendi gövde ayrıştırmasını yapar, bu yüzden Nest'in ayrıştırıcılarından önce bağlanır.
  app.use('/oidc', await app.get(OidcService).callback());
  app.enableShutdownHooks();
  await app.listen(config.port);
  console.log(`qLm API: http://localhost:${config.port}/v1/health`);
}
void bootstrap();
