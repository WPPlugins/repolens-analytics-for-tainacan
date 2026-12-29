<?php
/**
 * HTML permitido na saída do plugin (para wp_kses).
 *
 * Todo HTML montado pelo plugin passa por wp_kses() com esta lista antes de
 * ser impresso: textos e atributos já são escapados ao montar, e esta é a
 * segunda barreira, que remove qualquer tag ou atributo não previsto.
 *
 * @package RepoLens
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lista de tags e atributos.
 */
class AFTN_Kses {

	/**
	 * Cache da lista.
	 *
	 * @var array|null
	 */
	private static $allowed = null;

	/**
	 * Tags e atributos permitidos.
	 *
	 * @return array
	 */
	public static function allowed() {
		if ( null !== self::$allowed ) {
			return self::$allowed;
		}
		$common = array(
			'class'                 => true,
			'id'                    => true,
			'style'                 => true,
			'title'                 => true,
			'role'                  => true,
			'tabindex'              => true,
			'hidden'                => true,
			'aria-label'            => true,
			'aria-hidden'           => true,
			'aria-current'          => true,
			'aria-expanded'         => true,
			'aria-describedby'      => true,
			'aria-disabled'         => true,
			'aria-live'             => true,
			'data-aftn-widget'      => true,
			'data-aftn-category'    => true,
			'data-aftn-png'         => true,
			'data-aftn-period'      => true,
			'data-aftn-check'       => true,
			'data-aftn-check-terms' => true,
			'data-aftn-autosubmit'  => true,
			'data-aftn-cols'        => true,
			'data-aftn-cols-form'   => true,
			'data-aftn-items'       => true,
			'data-category'         => true,
			'data-param'            => true,
			'data-copy'             => true,
			'data-confirm'          => true,
		);
		$html   = array();
		foreach ( array( 'div', 'span', 'p', 'b', 'strong', 'em', 'i', 'small', 'br', 'h1', 'h2', 'h3', 'h4', 'ul', 'ol', 'li', 'code', 'pre', 'section', 'article', 'header', 'nav', 'aside', 'main', 'details', 'summary', 'thead', 'tbody', 'tfoot', 'caption', 'fieldset', 'legend', 'noscript', 'mark', 'abbr' ) as $tag ) {
			$html[ $tag ] = $common;
		}
		$html['details']['open'] = true;
		$html['a']               = $common + array(
			'href'     => true,
			'target'   => true,
			'rel'      => true,
			'download' => true,
		);
		$html['img']             = $common + array(
			'src'      => true,
			'alt'      => true,
			'width'    => true,
			'height'   => true,
			'loading'  => true,
			'decoding' => true,
		);
		$html['table']           = $common;
		$html['tr']              = $common;
		$html['th']              = $common + array(
			'scope'   => true,
			'colspan' => true,
			'rowspan' => true,
		);
		$html['td']              = $html['th'];
		$html['form']            = $common + array(
			'method'  => true,
			'action'  => true,
			'enctype' => true,
		);
		$field                   = $common + array(
			'name'           => true,
			'value'          => true,
			'type'           => true,
			'checked'        => true,
			'selected'       => true,
			'disabled'       => true,
			'readonly'       => true,
			'required'       => true,
			'placeholder'    => true,
			'min'            => true,
			'max'            => true,
			'step'           => true,
			'size'           => true,
			'maxlength'      => true,
			'accept'         => true,
			'multiple'       => true,
			'rows'           => true,
			'cols'           => true,
			'for'            => true,
			'form'           => true,
			'formnovalidate' => true,
			'autocomplete'   => true,
		);
		foreach ( array( 'input', 'select', 'option', 'optgroup', 'textarea', 'label', 'button' ) as $tag ) {
			$html[ $tag ] = $field;
		}
		$html['optgroup']['label'] = true;

		// Gráficos em SVG.
		$svg              = array(
			'class'              => true,
			'style'              => true,
			'role'               => true,
			'aria-label'         => true,
			'aria-hidden'        => true,
			'focusable'          => true,
			'fill'               => true,
			'fill-opacity'       => true,
			'fill-rule'          => true,
			'stroke'             => true,
			'stroke-width'       => true,
			'stroke-opacity'     => true,
			'stroke-dasharray'   => true,
			'stroke-linecap'     => true,
			'stroke-linejoin'    => true,
			'opacity'            => true,
			'transform'          => true,
			'data-aftn-category' => true,
		);
		$html['svg']      = $svg + array(
			'xmlns'   => true,
			'viewbox' => true,
			'width'   => true,
			'height'  => true,
		);
		$html['g']        = $svg;
		$html['title']    = array();
		$html['path']     = $svg + array( 'd' => true );
		$html['rect']     = $svg + array(
			'x'      => true,
			'y'      => true,
			'width'  => true,
			'height' => true,
			'rx'     => true,
			'ry'     => true,
		);
		$html['circle']   = $svg + array(
			'cx' => true,
			'cy' => true,
			'r'  => true,
		);
		$html['line']     = $svg + array(
			'x1' => true,
			'x2' => true,
			'y1' => true,
			'y2' => true,
		);
		$html['polyline'] = $svg + array( 'points' => true );
		$html['text']     = $svg + array(
			'x'           => true,
			'y'           => true,
			'dx'          => true,
			'dy'          => true,
			'font-size'   => true,
			'font-weight' => true,
			'text-anchor' => true,
		);
		self::$allowed    = $html;
		return $html;
	}
}
