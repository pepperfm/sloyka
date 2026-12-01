<?php

declare(strict_types=1);

namespace Sloyka\Tooling\Style;

use PhpCsFixer\Fixer\FixerInterface;
use PhpCsFixer\FixerDefinition\CodeSample;
use PhpCsFixer\FixerDefinition\FixerDefinition;
use PhpCsFixer\FixerDefinition\FixerDefinitionInterface;
use PhpCsFixer\Tokenizer\Analyzer\ClassyAnalyzer;
use PhpCsFixer\Tokenizer\Analyzer\NamespaceUsesAnalyzer;
use PhpCsFixer\Tokenizer\Token;
use PhpCsFixer\Tokenizer\Tokens;

/* Complements global_namespace_import for PHP scripts without a namespace. */
final class GlobalScriptClassesFixer implements FixerInterface
{
    public function getName(): string
    {
        return 'Sloyka/global_script_classes';
    }

    public function getDefinition(): FixerDefinitionInterface
    {
        return new FixerDefinition(
            'Qualify unimported global class references in global-namespace scripts.',
            [new CodeSample("<?php\nthrow new LogicException('Example');\n")],
        );
    }

    public function isCandidate(Tokens $tokens): bool
    {
        $namespaces = $tokens->getNamespaceDeclarations();

        return count($namespaces) === 1 && $namespaces[0]->isGlobalNamespace() && $tokens->isTokenKindFound(T_STRING);
    }

    public function isRisky(): bool
    {
        return false;
    }

    public function getPriority(): int
    {
        return 0;
    }

    public function supports(\SplFileInfo $file): bool
    {
        return true;
    }

    public function fix(\SplFileInfo $file, Tokens $tokens): void
    {
        $imports = [];
        foreach ((new NamespaceUsesAnalyzer())->getDeclarationsFromTokens($tokens) as $declaration) {
            if ($declaration->isClass()) {
                $imports[strtolower($declaration->getShortName())] = true;
            }
        }

        $analyzer = new ClassyAnalyzer();
        for ($index = $tokens->count() - 1; $index >= 0; --$index) {
            $token = $tokens[$index];
            if (!$token->isGivenKind(T_STRING) || isset($imports[strtolower($token->getContent())])) {
                continue;
            }

            $previous = $tokens->getPrevMeaningfulToken($index);
            if ($previous === null || $tokens[$previous]->isGivenKind(T_NS_SEPARATOR)) {
                continue;
            }

            if ($analyzer->isClassyInvocation($tokens, $index)) {
                $tokens->insertAt($index, new Token([T_NS_SEPARATOR, '\\']));
            }
        }
    }
}
