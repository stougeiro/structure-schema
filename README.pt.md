[English](README.md) | [Português](README.pt.md)

![PHP](https://img.shields.io/badge/PHP-%20^8.3-777BB4)
![PHPStan-Level](https://img.shields.io/badge/PHPStan-Level%209-224488)
![Pest-php](https://img.shields.io/badge/Tests-Passed-019733)
![License](https://img.shields.io/badge/License-MIT-777)

# Schema

Um **gate estrutural** leve para payloads PHP. Valida a forma antes que a
lógica de negócio valide o conteúdo.

## ✨ Recursos

- **Padrão gate estrutural**: valida a estrutura antes da lógica de negócio.
- **Schemas simples e explícitos**: regras definidas com arrays nativos e
  objetos `Schema` aninhados.
- **Mensagens com caminho completo**: o erro mostra exatamente onde falhou
  (`Invalid required [user.address.zip]: expected [int], got [string]`).
- **Schemas aninhados**: valide payloads complexos com qualquer profundidade.
- **Listas de schemas**: `$schema->many()` valida uma lista de objetos com a
  mesma estrutura.
- **Campos opcionais**: use o sufixo `:o` para uma **regra de campo** opcional
  (`string:o`, `int:o`, …) e `$schema->optional()` para um **schema aninhado**
  opcional. São mecanismos diferentes: `:o` marca a chave como opcional;
  `optional()` se aplica ao `Schema` aninhado.
- **Tipos anuláveis**: prefixe com `?` (ex.: `?string`).
- **Enum e Const**: `enum(a|b|c)` e `const(value)` — `const(x)` é um
  `enum(x)` de um item só. Ambos comparam o valor string normalizado (números
  viram string; `bool` nunca casa). Definições vazias são inválidas.
  Formatação decimal exata (ex.: `1.00`) é responsabilidade do domínio.
- **Tipos estritos**: `string`, `int`, `float`, `number`, `numeric`, `bool`,
  `boolean`, `array`, `list`, `object`, `null`, `resource`, `callable`,
  `enum(...)`, `const(...)`.
- **Dependência apenas de contrato**: único runtime é
  `stougeiro/structure-contract`.

---

## 🚦 O que o Schema é

O Schema valida a **estrutura** dos dados — não as regras de negócio.

Ele responde: **“este payload tem a forma correta?”**
- O campo existe?
- É do tipo certo?
- O aninhamento está correto?

Ele **não** responde: “este valor faz sentido?” (e-mail entregável, ID
existente, valor dentro do limite). Isso é outra responsabilidade.

---

## 🏗️ O padrão gate

```
Entrada → Gate estrutural → Lógica de negócio → Saída
```

Validação estrutural é barata; validação de negócio é mais rica. O Schema roda
primeiro porque é a ordem correta: um payload malformado não precisa de regras
de negócio.

```php
$schema = new Schema([
    'email' => 'string',
    'amount' => 'float',
]);

if ( ! $schema->validate($data, $error)) {
    return response(422, $error);
}

$email = EmailService::validate($data['email']);
```

---

## 📦 Instalação

```bash
composer require stougeiro/structure-schema
```

## 🚀 Uso

**`bool` vs `boolean`:**
- `bool` é permissivo — aceita `true`, `false`, `1`, `0`, `"true"`, `"false"`.
- `boolean` é estrito — apenas `true` e `false`.

**`int` / `float` vs `number` vs `numeric`:**
- `int` e `float` são estritos (tipos nativos).
- `number` aceita `int` e `float`.
- `numeric` também aceita strings numéricas (`"123"`, `"3.14"`).

**`array` vs `list`:**
- `array` aceita qualquer array.
- `list` aceita apenas arrays sequenciais.

### Validação simples

```php
use STDW\Structure\Schema\Schema;

$schema = new Schema([
  'name' => 'string',
  'age' => 'int',
]);

$payload = [
  'name' => 'Sidney',
  'age' => 42,
];

$schema->validate($payload); // true
```

### Validação complexa

```php
$schema = schema([
  'id' => 'int',
  'name' => 'string',
  'email' => 'string',
  'status' => 'enum(active|inactive|pending)',
  'metadata' => schema([
    'ip' => 'string',
    'userAgent' => 'string:o',
  ])->optional(),
]);

$payload = [
  'id'     => 1,
  'name'   => 'Sidney',
  'email'  => 'sidney@example.com',
  'status' => 'active',
  'metadata' => [
    'ip' => '127.0.0.1',
  ],
];

$schema->validate($payload); // true
```

### Lista de schemas aninhados

```php
$schema = schema([
  'users' => schema([
    'id'   => 'int',
    'name' => 'string',
  ])->many(),
  'tags' => schema([
    'label' => 'string',
  ])->many()->optional(),
]);

$payload = [
  'users' => [
    ['id' => 1, 'name' => 'Sidney'],
    ['id' => 2, 'name' => 'Ana'],
  ],
];

$schema->validate($payload); // true
```

Erros incluem o índice da lista no caminho:

```php
$payload['users'][1]['name'] = 123;

$schema->validate($payload, $error);

echo $error; // Invalid required [users.1.name]: expected [string], got [int]
```

Em modo desenvolvimento, a mensagem também mostra o valor recebido:
`got [123 (int)]`.

Um campo que espera um schema aninhado mas recebe outro tipo falha sem
lançar exceção:

```php
$schema = schema([
  'snippet' => schema(['log' => 'int:o'])->optional(),
]);

$schema->validate(['snippet' => 10], $error);

echo $error; // Invalid optional [snippet]: expected [array], got [int]
```

### Schemas aninhados opcionais

`:o` é um sufixo de regra de campo (chave opcional); `optional()` é para
schemas aninhados.

Para um schema aninhado, `optional()` significa “sem conteúdo”: a chave pode
estar ausente, ser `null` ou um array vazio. Qualquer array não vazio é
validado normalmente.

```php
$schema = schema([
  'profile' => schema([
    'bio' => 'string',
  ])->optional(),
]);

$schema->validate([]);                            // true
$schema->validate(['profile' => null]);           // true
$schema->validate(['profile' => []]);             // true
$schema->validate(['profile' => ['bio' => 'x']]);  // true
```

> `optional()` e `many()` **mutam** a instância em que são chamados. Crie uma
> instância dedicada por campo; não compartilhe a mesma instância entre campos.

## 🔥 Tratamento de erros

`Schema::validate()` aceita um segundo parâmetro por referência que recebe a
primeira mensagem de erro quando o payload é inválido:

```php
use STDW\Structure\Schema\Schema;

$schema = new Schema([
  'name' => 'string',
  'age'  => 'int',
]);

$payload = [
  'name' => 'Sidney',
  'age'  => '12',
];

if ( ! $schema->validate($payload, $error)) {
  echo $error; // Invalid required [age]: expected [int], got [string]
}
```

Por padrão, os erros são seguros para exposição/log: incluem o caminho, o tipo
esperado e o tipo real, mas nunca o valor do payload.

Uma definição de schema malformada (tipo desconhecido, `enum()` inválido ou
entrada que não é string/`Schema`) lança `SchemaException` em vez de retornar
`false`. Incompatibilidade do payload continua retornando `false` e preenchendo
`$error`.

### Verbosidade dos erros

Desenvolvimento e testes podem optar por mensagens detalhadas:

```php
use STDW\Structure\Schema\Schema;

Schema::development();

$schema->validate(['age' => '12'], $error);
echo $error; // Invalid required [age]: expected [int], got ['12' (string)]
```

`Schema::development()` é configuração de processo; chame uma vez no bootstrap,
não por requisição. Use `Schema::production()` para restaurar o padrão redigido
(por exemplo, ao fim de um teste). Produção não precisa de chamada: o padrão é
redigido.

### Performance

Schema é leve. Sem dependências externas e com overhead mínimo. A representação
compilada é cacheada por instância e reutilizada.

### Workers de longa duração

Schema não guarda estado de requisição. A representação compilada depende apenas
da definição, então uma instância pode ser reutilizada com segurança entre
requisições e corrotinas.

- **FPM:** construa o schema onde a configuração vive (bootstrap/container).
  Compila uma vez por instância e é reutilizado na requisição.
- **Swoole, RoadRunner, Octane e workers de fila:** construa o schema no boot do
  worker e reutilize. A compilação é amortizada.

Configure a verbosidade no mesmo ponto de boot. O padrão é redigido;
desenvolvimento/testes chamam `Schema::development()`.

---

## 🧠 Por quê?

Aplicações PHP modernas passam arrays por todo lado — payloads de API,
configuração, JSON decodificado, mensagens de evento. O PHP não oferece validação
estrutural nativa.

O Schema preenche essa lacuna — não como validador de negócio, mas como gate
estrutural.

**O que o Schema garante:**
- o payload tem os campos esperados;
- cada campo tem o tipo esperado;
- estruturas aninhadas batem com a forma esperada;
- erros apontam exatamente onde a estrutura quebra.

**O que fica com você:**
- se o e-mail é entregável;
- se o valor está dentro do limite;
- se o ID existe no banco.

## 🤝 Contribuições

Contribuições são bem-vindas.
Sinta-se à vontade para abrir issues ou enviar pull requests.

<br>

[<img src="https://cdn.buymeacoffee.com/buttons/v2/default-yellow.png" width="170"/>](https://www.buymeacoffee.com/stougeiro)
