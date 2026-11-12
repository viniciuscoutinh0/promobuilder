import { Link } from "react-router-dom";

const NotFound = () => (
  <main className="flex min-h-screen items-center justify-center bg-background">
    <div className="text-center">
      <h1 className="mb-4 text-4xl font-bold">404</h1>
      <p className="mb-4 text-xl text-muted-foreground">Página não encontrada</p>
      <Link to="/" className="text-primary underline">
        Voltar para o início
      </Link>
    </div>
  </main>
);

export default NotFound;
