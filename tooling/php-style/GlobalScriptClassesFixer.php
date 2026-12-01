<?php

declare(strict_types=1);

namespace Sloyka\Tooling\Style;

use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Use_;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;

final class GlobalScriptClassesFixer
{
    public function fix(string $source): string
    {
        $nodes = new ParserFactory()->createForNewestSupportedVersion()->parse($source) ?? [];
        foreach ($nodes as $node) {
            if ($node instanceof Namespace_) {
                return $source;
            }
        }

        $resolver = new class extends NameResolver {
            /**
             * @var list<int>
             */
            public array $positions = [];

            protected function resolveName(Name $name, int $type): Name
            {
                $resolved = parent::resolveName($name, $type);
                if ($type === Use_::TYPE_NORMAL && $name->isUnqualified() && $resolved->isFullyQualified() && $name->toString() === $resolved->toString()) {
                    $this->positions[] = $name->getStartFilePos();
                }

                return $resolved;
            }
        };

        new NodeTraverser($resolver)->traverse($nodes);
        rsort($resolver->positions);
        foreach ($resolver->positions as $position) {
            $source = substr_replace($source, '\\', $position, 0);
        }

        return $source;
    }
}
